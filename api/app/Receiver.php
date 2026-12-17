<?php

namespace App;

use App\Jobs\Deliver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class Receiver
{
    public static function sign(int $uid, string $time, string $raw): string
    {
        return hash_hmac('sha256', "$uid.$time.$raw", config('services.machine.key'));
    }

    public static function accept(int $uid, string $time, string $raw, string $signature): array
    {
        abort_unless(ctype_digit($time) && abs(time() - (int) $time) <= 300 && hash_equals(self::sign($uid, $time, $raw), $signature), 401, '簽章錯誤或已逾時');
        $payload = json_decode($raw, true);
        abort_unless(is_array($payload), 422, 'Invalid JSON');
        $data = Validator::make(['data' => $payload], ['data' => 'array:event,mode', 'data.event' => ['required', 'string', 'regex:/^E[0-9]{1,12}$/D'], 'data.mode' => 'required|in:normal,flaky,offline'])->validate()['data'];

        return DB::transaction(function () use ($uid, $data) {
            abort_unless(DB::table('users')->where('id', $uid)->lockForUpdate()->first(), 404);
            $keys = ['user_id' => $uid, 'event' => $data['event']];
            $existing = DB::table('deliveries')->where($keys)->first();
            if ($existing) {
                abort_if($existing->mode !== $data['mode'], 409, '事件內容衝突');

                return ['duplicate' => true];
            }
            $id = DB::table('deliveries')->insertGetId($keys + ['mode' => $data['mode'], 'created_at' => now(), 'updated_at' => now()]);
            Deliver::dispatch($id, 0)->afterCommit();

            return ['duplicate' => false];
        });
    }
}
