<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Backup\RestoreBackup;
use App\Domain\Backup\BackupException;
use App\Domain\Backup\BackupStore;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Backup and restore of the whole database (admins only; see routes), as legacy admin/backup.php. */
class BackupController extends Controller
{
    public function __construct(private BackupStore $store) {}

    /** The safety copies and the server's upload limits. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'safety_copies' => $this->store->safetyCopies(),
            'upload_max' => (string) ini_get('upload_max_filesize'),
            'post_max' => (string) ini_get('post_max_size'),
        ]])->header('Cache-Control', 'no-store');
    }

    /** { with_icd }: the backup file, streamed. */
    public function download(Request $request, Clock $clock): StreamedResponse
    {
        $withIcd = $request->boolean('with_icd');
        Log::info('[MRA] backup downloaded', ['user_id' => $request->user()->id, 'with_icd' => $withIcd]);

        return response()->streamDownload(function () use ($withIcd) {
            @set_time_limit(0);
            $this->store->write($withIcd, function (string $text): void {
                echo $text;
                flush();
            });
        }, 'mra_backup_'.$clock->now()->format('Ymd_His').'.sql', [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function safetyCopy(string $name): BinaryFileResponse
    {
        $path = $this->store->safetyCopyPath($name);
        abort_if($path === null, 404);

        return response()->download($path, $name, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    /** Multipart: backup_file (.sql), confirm_ack, confirm_text = "กู้คืน". */
    public function restore(Request $request, RestoreBackup $restore): JsonResponse
    {
        $request->validate([
            'backup_file' => ['required', 'file'],
            'confirm_ack' => ['accepted'],
            'confirm_text' => ['required', 'string', 'in:กู้คืน'],
        ], [
            'backup_file.required' => 'กรุณาเลือกไฟล์สำรอง',
            'backup_file.file' => 'อัปโหลดไฟล์ไม่สำเร็จ (ไฟล์อาจใหญ่เกิน upload_max_filesize = '.ini_get('upload_max_filesize').')',
            'backup_file.uploaded' => 'อัปโหลดไฟล์ไม่สำเร็จ (ไฟล์อาจใหญ่เกิน upload_max_filesize = '.ini_get('upload_max_filesize').')',
            'confirm_ack.accepted' => 'กรุณาติ๊กยืนยันว่าเข้าใจว่าข้อมูลปัจจุบันจะถูกแทนที่',
            'confirm_text.required' => 'กรุณาพิมพ์คำว่า "กู้คืน" เพื่อยืนยัน',
            'confirm_text.in' => 'กรุณาพิมพ์คำว่า "กู้คืน" ให้ถูกต้อง',
        ]);
        $file = $request->file('backup_file');
        if (preg_match('/\.sql$/i', (string) $file->getClientOriginalName()) !== 1) {
            return $this->refused('รองรับเฉพาะไฟล์ .sql ที่สำรองจากระบบนี้');
        }
        @set_time_limit(0);
        try {
            return response()->json(['data' => $restore->run((string) $file->getRealPath(), (int) $request->user()->id)]);
        } catch (BackupException $e) {
            Log::warning('[MRA] restore refused', ['user_id' => $request->user()->id, 'reason' => $e->getMessage()]);

            return $this->refused($e->getMessage());
        }
    }

    private function refused(string $reason): JsonResponse
    {
        return response()->json(['message' => 'กู้คืนไม่สำเร็จ — ข้อมูลเดิมไม่ถูกเปลี่ยนแปลง: '.$reason], 422);
    }
}
