<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class MainSetting extends Model
{
    public const SECRET_KEYS = [
        'health_id_client_secret',
        'provider_id_secret_key',
        'moph_alert_client_secret',
        'smart_emr_api_key',
    ];

    protected $table = 'main_setting';
    protected $primaryKey = 'name';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'name',
        'value',
    ];

    /**
     * ตรวจสอบว่าสตริงมีโครงสร้างแบบ payload ที่เข้ารหัสด้วย Laravel Crypt หรือไม่
     * ใช้ป้องกันการเข้ารหัสซ้ำ (double-encrypt) และป้องกันการส่ง ciphertext ดิบออกไปใช้งาน
     * เมื่อ APP_KEY ไม่ตรงกับคีย์ที่ใช้เข้ารหัสเดิม
     */
    public static function looksEncrypted(?string $value): bool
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
     * ตรวจสอบว่าค่าถูกเข้ารหัสด้วย Laravel Crypt แล้วหรือไม่
     * คืน true ทั้งกรณีถอดรหัสด้วย APP_KEY ปัจจุบันได้ และกรณีเป็น payload ของ APP_KEY อื่น
     */
    public static function isEncrypted(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        if (self::looksEncrypted($value)) {
            return true;
        }
        try {
            Crypt::decryptString($value);
            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    /**
     * ตรวจสอบว่ามีการตั้งค่าคีย์นี้ไว้แล้วหรือไม่ (โดยไม่ต้องส่งค่าจริงออกหน้าเว็บ)
     */
    public static function hasValue(string $name): bool
    {
        try {
            $val = static::where('name', $name)->value('value');
            return $val !== null && $val !== '';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Get a setting value by name with optional default.
     * Auto-decrypts keys listed in SECRET_KEYS (backward-compatible with legacy plaintext).
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $name, $default = null)
    {
        try {
            $setting = static::where('name', $name)->first();
            if ($setting && $setting->value !== null && $setting->value !== '') {
                if (in_array($name, self::SECRET_KEYS, true)) {
                    try {
                        return Crypt::decryptString($setting->value);
                    } catch (DecryptException $e) {
                        if (self::looksEncrypted($setting->value)) {
                            Log::warning('MainSetting secret decryption failed (APP_KEY mismatch?)', [
                                'name' => $name,
                                'error' => $e->getMessage(),
                            ]);
                            return $default;
                        }
                        return $setting->value;
                    }
                }
                return $setting->value;
            }
        } catch (\Throwable $e) {
            return $default;
        }
        return $default;
    }

    /**
     * Set a setting value by name.
     * Auto-encrypts keys listed in SECRET_KEYS before persisting to DB.
     *
     * @param string $name
     * @param mixed $value
     * @return static|null
     */
    public static function set(string $name, $value)
    {
        try {
            $stored = $value;
            if (in_array($name, self::SECRET_KEYS, true)
                && is_string($value)
                && $value !== ''
                && !self::isEncrypted($value)) {
                $stored = Crypt::encryptString($value);
            }

            return static::updateOrCreate(
                ['name' => $name],
                ['value' => $stored]
            );
        } catch (\Throwable $e) {
            return null;
        }
    }
}
