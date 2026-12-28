<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\User as Authenticatable; // สำคัญ: ใช้แทน Model
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Hospital extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'hospcode',
        'name',
        'token_api',
        'is_active',
    ];

    protected $hidden = [
        'token_api',
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * เข้ารหัส token_api ด้วย APP_KEY (AES-256) ก่อนบันทึกลงฐานข้อมูลเสมอ
     * โดยป้องกันการเข้ารหัสซ้ำหากค่าที่ส่งเข้ามาถูกเข้ารหัสไว้แล้ว
     */
    public function setTokenApiAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['token_api'] = $value;
            return;
        }

        if (self::isEncryptedToken($value)) {
            $this->attributes['token_api'] = $value;
            return;
        }

        $this->attributes['token_api'] = Crypt::encryptString($value);
    }

    /**
     * ถอดรหัส token_api เพื่อใช้งานภายในระบบหรือเมื่อ Admin กดแสดง/คัดลอก
     * รองรับข้อมูลเก่าที่เป็น plaintext (backward-compatible)
     */
    public function getDecryptedTokenApi(): ?string
    {
        $raw = $this->attributes['token_api'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (DecryptException $e) {
            if (self::looksEncryptedToken($raw)) {
                Log::warning('Hospital token_api decryption failed (APP_KEY mismatch?)', [
                    'hospcode' => $this->attributes['hospcode'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                return null;
            }
            // ข้อมูลเก่าที่ยังไม่ถูกเข้ารหัส — คืนค่าเดิมเพื่อไม่ให้ระบบที่รันอยู่สะดุด
            return $raw;
        }
    }

    /**
     * คืนค่า Token แบบปิดบังตรงกลางสำหรับแสดงบนหน้าเว็บโดยไม่เปิดเผยค่าจริงใน HTML
     */
    public function getMaskedTokenApi(): string
    {
        $plain = $this->getDecryptedTokenApi();
        if ($plain === null || $plain === '') {
            return '';
        }

        $len = strlen($plain);
        if ($len <= 12) {
            return str_repeat('•', max(8, $len));
        }

        return substr($plain, 0, 6) . '••••••••' . substr($plain, -5);
    }

    /**
     * ตรวจสอบว่าสตริงมีโครงสร้างแบบ payload ที่เข้ารหัสด้วย Laravel Crypt หรือไม่
     * ใช้ป้องกันการเข้ารหัสซ้ำ (double-encrypt) และป้องกันการส่ง ciphertext ดิบออกไปใช้งาน
     * เมื่อ APP_KEY ไม่ตรงกับคีย์ที่ใช้เข้ารหัสเดิม
     */
    public static function looksEncryptedToken(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            return false;
        }

        $payload = json_decode($decoded, true);
        if (!is_array($payload)) {
            return false;
        }

        foreach (['iv', 'value', 'mac'] as $item) {
            if (!isset($payload[$item]) || !is_string($payload[$item])) {
                return false;
            }
        }

        if (isset($payload['tag']) && !is_string($payload['tag'])) {
            return false;
        }

        $iv = base64_decode($payload['iv'], true);
        if ($iv === false) {
            return false;
        }

        $cipher = strtolower((string) config('app.cipher', 'AES-256-CBC'));
        $ivLength = openssl_cipher_iv_length($cipher);

        return $ivLength !== false && strlen($iv) === $ivLength && (
            ($payload['mac'] !== '' && strlen($payload['mac']) === 64 && ctype_xdigit($payload['mac']))
            || ($payload['mac'] === '' && isset($payload['tag']) && $payload['tag'] !== '')
        );
    }

    /**
     * ตรวจสอบว่าสตริงเป็น payload ที่เข้ารหัสด้วย Laravel Crypt แล้วหรือไม่
     * คืน true ทั้งกรณีถอดรหัสด้วย APP_KEY ปัจจุบันได้ และกรณีเป็น payload ของ APP_KEY อื่น
     */
    public static function isEncryptedToken(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (self::looksEncryptedToken($value)) {
            return true;
        }

        try {
            Crypt::decryptString($value);
            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    // ถ้าใช้ hospcode เป็นตัว login
    public function getAuthIdentifierName()
    {
        return 'hospcode';
    }
}
