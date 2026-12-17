<?php

namespace Tests\Feature;

use App\Jobs\Deliver;
use App\Receiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_signature_and_replay(): void
    {
        Queue::fake();
        $this->withToken($this->postJson('/api/session')->json('token'));
        $uid = $this->getJson('/api/events')->json('uid');
        $raw = '{"event":"E1","mode":"offline"}';
        $send = function ($t, $body) use ($raw, $uid) {
            return $this->call('POST', "/api/hooks/$uid", [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TIME' => (string) $t, 'HTTP_X_SIGNATURE' => Receiver::sign($uid, (string) $t, $raw)], $body);
        };
        $send(time() - 310, $raw)->assertUnauthorized();
        $send(time(), $raw.' ')->assertUnauthorized();
        $send(time(), $raw)->assertStatus(202)->assertJsonPath('duplicate', false);
        $send(time(), $raw)->assertJsonPath('duplicate', true);
        Queue::assertPushed(Deliver::class, 1);
        $this->postJson('/api/simulate', ['event' => 'E1', 'mode' => 'normal'])->assertConflict();
        $job = new Deliver(1, 0);
        for ($i = 0; $i < 2; $i++) {
            try {
                $job->handle();
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('Simulated outage', $e->getMessage());
            }
        }
        $job->handle();
        $this->assertDatabaseHas('deliveries', ['status' => 'dead', 'attempts' => 3]);
        $this->postJson('/api/events/E1/replay')->assertOk();
        $job->handle();
        $this->assertDatabaseCount('receipts', 0);
        $next = new Deliver(1, 1);
        $next->handle();
        $next->handle();
        $this->assertDatabaseCount('receipts',1);
        $this->postJson('/api/events/E1/replay')->assertConflict();
    }
}
