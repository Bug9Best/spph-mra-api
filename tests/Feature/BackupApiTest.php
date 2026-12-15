<?php

use App\Domain\Backup\BackupFormat;
use App\Domain\Shared\Clock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    app()->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-16 10:00:00');
        }
    });
    $this->dir = sys_get_temp_dir().'/mra-backup-test-'.uniqid();
    config(['mra.backup_dir' => $this->dir, 'mra.version' => '4.0.0']);
    DB::table('master_wards')->insert([['name' => "ตึก 'A'"], ['name' => 'ตึก B']]);
    DB::table('icd10')->insert(['Code' => 'A00', 'Description' => 'Cholera']);
    DB::table('login_attempts')->insert(['username' => 'x', 'ip' => '127.0.0.1']);
});

afterEach(fn () => File::deleteDirectory($this->dir));

/** The backup file the API streams. */
function backupText(bool $withIcd = false): string
{
    return test()->postJson('/api/v1/admin/backup/download', ['with_icd' => $withIcd])->assertOk()->streamedContent();
}

function restoreFile(string $content, array $fields = [], string $name = 'mra_backup.sql'): TestResponse
{
    return test()->post('/api/v1/admin/backup/restore', [
        'backup_file' => UploadedFile::fake()->createWithContent($name, $content),
        'confirm_ack' => '1',
        'confirm_text' => 'กู้คืน',
        ...$fields,
    ], ['Accept' => 'application/json']);
}

/** A file with a valid marker and checksum around the given data lines. */
function signedBackup(string $lines): string
{
    $body = BackupFormat::header('3.2.0', '2026-11-09 10:00:00', ['master_wards']).$lines;

    return $body.BackupFormat::FOOTER.hash('sha256', $body)."\n";
}

it('keeps backups for admins', function () {
    $this->getJson('/api/v1/admin/backup')->assertUnauthorized();
    signIn();
    $this->getJson('/api/v1/admin/backup')->assertForbidden();
    $this->postJson('/api/v1/admin/backup/download')->assertForbidden();
    restoreFile('x')->assertForbidden();
});

it('writes every table but login history, the ICD tables only on request, in the legacy format', function () {
    signIn('admin');

    $text = backupText();

    expect($text)->toStartWith("-- MRA-BACKUP v1\n-- version: 4.0.0\n-- created: 2026-12-16 10:00:00\n-- tables: ")
        ->toContain("DELETE FROM `master_wards`;\nINSERT INTO `master_wards` (`id`,`name`")
        ->toContain("'ตึก ''A'''")
        ->not->toContain('`login_attempts`')
        ->not->toContain('`migrations`')
        ->not->toContain('`icd10`');
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $text);
    rewind($stream);
    expect(BackupFormat::verify($stream)->tables)->toContain('master_wards', 'users')->not->toContain('icd10');
    expect(backupText(true))->toContain('INSERT INTO `icd10`');
});

it('restores a backup in full after saving the current data as a safety copy', function () {
    $admin = signIn('admin');
    $text = backupText();
    DB::table('master_wards')->where('name', 'ตึก B')->delete();
    DB::table('master_wards')->insert(['name' => 'ตึกใหม่']);

    $data = restoreFile($text)->assertOk()->json('data');

    expect($data)->toMatchArray(['version' => '4.0.0', 'created' => '2026-12-16 10:00:00', 'safety_copy' => 'pre_restore_20261216_100000.sql', 'skipped' => []])
        ->and($data['rows']['master_wards'])->toBe(2)
        ->and(DB::table('master_wards')->orderBy('id')->pluck('name')->all())->toBe(["ตึก 'A'", 'ตึก B'])
        ->and(DB::table('users')->where('id', $admin->id)->exists())->toBeTrue()
        ->and(DB::table('login_attempts')->count())->toBe(1);

    $this->getJson('/api/v1/admin/backup')->assertOk()
        ->assertJsonPath('data.safety_copies.0.name', 'pre_restore_20261216_100000.sql')
        ->assertJsonPath('data.upload_max', ini_get('upload_max_filesize'));
    $copy = $this->get('/api/v1/admin/backup/safety-copies/pre_restore_20261216_100000.sql')->assertOk();
    expect(file_get_contents($copy->baseResponse->getFile()->getPathname()))->toContain('ตึกใหม่');
    $this->get('/api/v1/admin/backup/safety-copies/..%2F.env')->assertNotFound();
});

it('passes over lines of tables a backup never holds, as in files from the legacy app', function () {
    signIn('admin');

    $data = restoreFile(signedBackup("DELETE FROM `migrations`;\nDELETE FROM `master_wards`;\nINSERT INTO `master_wards` (`id`,`name`) VALUES ('9','ตึก C');\n"))->assertOk()->json('data');

    expect($data['skipped'])->toBe(['migrations'])
        ->and(DB::table('master_wards')->pluck('name')->all())->toBe(['ตึก C']);
});

it('refuses a file that is not a whole, untouched backup and changes nothing', function (string $content, string $reason) {
    signIn('admin');

    restoreFile($content)->assertUnprocessable()->assertJsonPath('message', 'กู้คืนไม่สำเร็จ — ข้อมูลเดิมไม่ถูกเปลี่ยนแปลง: '.$reason);

    expect(DB::table('master_wards')->count())->toBe(2)
        ->and(File::isDirectory($this->dir) ? File::files($this->dir) : [])->toBe([]);
})->with([
    'not a backup' => ['SELECT 1;', 'ไม่ใช่ไฟล์สำรองของระบบ MRA'],
    'cut short' => ["-- MRA-BACKUP v1\nDELETE FROM `master_wards`;\n", 'ไฟล์ไม่สมบูรณ์ (ไม่พบท้ายไฟล์) อาจดาวน์โหลดหรืออัปโหลดไม่ครบ'],
    'edited' => [str_replace('ตึก C', 'ตึก D', signedBackup("INSERT INTO `master_wards` (`id`,`name`) VALUES ('9','ตึก C');\n")), 'ไฟล์ถูกแก้ไขหรือเสียหาย (checksum ไม่ตรง)'],
    'tampered' => [(function () {
        $text = signedBackup("DELETE FROM `master_wards`;\n");

        return str_replace('DELETE FROM `master_wards`;', 'DELETE FROM `users`;', $text);
    })(), 'ไฟล์ถูกแก้ไขหรือเสียหาย (checksum ไม่ตรง)'],
]);

it('rolls everything back when a line fails, keeping the safety copy', function () {
    signIn('admin');

    restoreFile(signedBackup("DELETE FROM `master_wards`;\nDROP TABLE `users`;\n"))
        ->assertUnprocessable()->assertJsonPath('message', 'กู้คืนไม่สำเร็จ — ข้อมูลเดิมไม่ถูกเปลี่ยนแปลง: บรรทัด 6 ไม่อยู่ในรูปแบบที่อนุญาต');
    restoreFile(signedBackup("DELETE FROM `master_wards`;\nDELETE FROM `nope`;\n"))
        ->assertUnprocessable()->assertJsonPath('message', 'กู้คืนไม่สำเร็จ — ข้อมูลเดิมไม่ถูกเปลี่ยนแปลง: ไม่พบตาราง `nope` ในฐานข้อมูลนี้ (ต้องติดตั้งโครงสร้างฐานข้อมูลให้ครบก่อน)');

    expect(DB::table('master_wards')->count())->toBe(2)
        ->and(DB::table('users')->count())->toBe(1);
});

it('asks for the confirmation and a .sql file', function () {
    signIn('admin');

    restoreFile(signedBackup(''), ['confirm_ack' => '0', 'confirm_text' => 'restore'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_ack' => 'กรุณาติ๊กยืนยันว่าเข้าใจว่าข้อมูลปัจจุบันจะถูกแทนที่', 'confirm_text' => 'กรุณาพิมพ์คำว่า "กู้คืน" ให้ถูกต้อง']);
    restoreFile(signedBackup(''), [], 'backup.txt')->assertUnprocessable()->assertJsonPath('message', 'กู้คืนไม่สำเร็จ — ข้อมูลเดิมไม่ถูกเปลี่ยนแปลง: รองรับเฉพาะไฟล์ .sql ที่สำรองจากระบบนี้');
});
