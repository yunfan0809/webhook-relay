<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Local demo only. Each session is isolated and intentionally disposable.
Route::post('/session', function () {
    $user = User::create(['name' => 'Demo', 'email' => Str::uuid().'@example.invalid', 'password' => Str::random(48)]);

    return ['token' => $user->createToken('demo', ['*'], now()->addHours(4))->plainTextToken];
})->middleware('throttle:30,1');

use App\Jobs\Deliver;
use App\Receiver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

Route::post('/hooks/{uid}', fn (Request $r, int $uid) => response()->json(Receiver::accept($uid, $r->header('X-Time', ''), $r->getContent(), $r->header('X-Signature', '')), 202))->whereNumber('uid');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/events', fn (Request $r) => ['uid' => $r->user()->id, 'events' => DB::table('deliveries')->where('user_id', $r->user()->id)->latest('id')->limit(50)->get()]);
    Route::post('/simulate', function (Request $r) {
        $id = $r->user()->id;
        $time = (string) time();
        $raw = $r->getContent();

        return Receiver::accept($id, $time, $raw, $r->boolean('bad') ? 'bad' : Receiver::sign($id, $time, $raw));
    });
    Route::post('/events/{event}/replay', function (Request $r, string $event) {
        return DB::transaction(function () use ($r, $event) {
            $q = DB::table('deliveries')->where(['user_id' => $r->user()->id, 'event' => $event]);
            $row = $q->lockForUpdate()->first();
            abort_unless($row, 404);
            $stale = in_array($row->status, ['queued', 'retrying']) && strtotime($row->updated_at) < time() - 120;
            abort_unless($row->status === 'dead' || $stale, 409, '僅能重送死信或停滯事件');
            $version = $row->generation + 1;
            $q->update(['generation' => $version, 'status' => 'queued', 'attempts' => 0, 'updated_at' => now()]);
            Deliver::dispatch($row->id, $version)->afterCommit();

            return ['queued' => true];
        });
    });
});
