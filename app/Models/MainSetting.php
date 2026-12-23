<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class MainSetting extends Model
{
    public const SECRET_KEYS = [
        'health_id_client_secret',
        'provider_id_secret_key',
        'moph_alert_client_secret',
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
     * ตรวจสอบว่าค่าถูกเข้ารหัสด้วย Laravel Crypt แล้วหรือไม่
     */
    public static function isEncrypted(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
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
                    } catch (DecryptException) {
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
