<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DatabaseBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/** สำรองและกู้คืนฐานข้อมูล (route อยู่ในกลุ่ม auth:web + admin) */
class BackupController extends Controller
{
    public function __construct(protected DatabaseBackupService $backup)
    {
    }

    /** กลับไปที่แท็บสำรองข้อมูลในหน้าตั้งค่าระบบ */
    private function tab()
    {
        return redirect(route('manage.settings') . '#backup');
    }

    public function index()
    {
        return $this->tab();
    }

    public function store()
    {
        try {
            $result = $this->backup->create('manual');
            $this->backup->prune();
        } catch (\Throwable $e) {
            return $this->tab()->with('backup_error', 'สำรองข้อมูลไม่สำเร็จ: ' . $e->getMessage());
        }

        return $this->tab()->with('success', "สำรองข้อมูลสำเร็จ: {$result['filename']} ({$result['size']}, {$result['tables']} ตาราง, " . number_format($result['rows']) . ' แถว)');
    }

    public function download(string $filename)
    {
        $path = $this->backup->path($filename);
        abort_if($path === null, 404);

        return response()->download($path, $filename, ['Content-Type' => 'application/gzip']);
    }

    public function destroy(string $filename)
    {
        abort_unless($this->backup->delete($filename), 404);

        return $this->tab()->with('success', "ลบไฟล์สำรอง {$filename} เรียบร้อยแล้ว");
    }

    /** กู้คืนต้องยืนยันด้วยรหัสผ่านของผู้ดูแลที่กำลังใช้งาน */
    public function restore(Request $request, string $filename)
    {
        abort_if($this->backup->path($filename) === null, 404);

        $password = (string) $request->input('password');
        if ($password === '' || !Hash::check($password, (string) Auth::user()->password)) {
            return $this->tab()->with('backup_error', 'รหัสผ่านไม่ถูกต้อง จึงยังไม่ได้กู้คืนข้อมูล');
        }

        try {
            $result = $this->backup->restore($filename);
        } catch (\Throwable $e) {
            return $this->tab()->with('backup_error', $e->getMessage());
        }

        return $this->tab()->with(
            'success',
            "กู้คืนข้อมูลสำเร็จ ข้อมูลก่อนกู้คืนถูกเก็บไว้ที่ {$result['safety_backup']} (หากกู้คืนจากเวอร์ชันเก่า แนะนำกด Upgrade Structure ในแท็บปรับปรุงระบบ)"
        );
    }
}
