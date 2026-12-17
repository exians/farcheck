<?php

namespace App\Installation;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class Installation
{
    public static function installed(): bool
    {
        return DB::table('installations')->where('id', 1)->whereNotNull('installed_at')->exists();
    }

    public static function lock(): void
    {
        DB::table('installations')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    public function complete(string $name, string $email, string $password, string $timezone, string $location): User
    {
        $secret = file_get_contents(config('farcheck.worker_key_path'));
        if ($secret === false || !preg_match('/\A[a-f0-9]{64}\z/', $secret)) {
            throw new RuntimeException('Local worker key unavailable');
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->is_admin = true;

        return DB::transaction(function () use ($user, $timezone, $location, $secret): User {
            self::lock();
            abort_if(self::installed(), 404);

            $user->save();
            DB::table('workers')->insert([
                'name' => $location,
                'is_local' => true,
                'key_hash' => hash('sha256', $secret),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('installations')->where('id', 1)->update([
                'timezone' => $timezone,
                'installed_at' => now(),
            ]);

            return $user;
        });
    }
}
