<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EnablesMailFeatures;
use Tests\TestCase;

class InvitationMailTest extends TestCase
{
    use EnablesMailFeatures;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertExitCode(0);
        config(['mail.default' => 'array']);
        $this->enableMailFeatures();
    }

    private function create(): string
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        return $this
            ->postJson('/api/v1/invitations', [
                'role' => 'owner',
                'locale' => 'de',
                'email' => 'recipient@example.com',
            ])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_invitation_waits_for_commit_and_queue_payload_is_encrypted(): void
    {
        $payload = '';
        Queue::before(function (JobProcessing $event) use (&$payload): void {
            $payload = $event->job->getRawBody();
        });
        DB::beginTransaction();
        $this->create();
        $this->assertSame('', $payload);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        DB::commit();
        $this->assertStringNotContainsString('recipient@example.com', $payload);
        $data = json_decode($payload, true);
        $command = unserialize(decrypt($data['data']['command']));
        $this->assertInstanceOf(InvitationNotification::class, $command->notification);
        $this->assertStringNotContainsString($command->notification->token, $payload);
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertStringContainsString('Einladung zu madlink', $mail->getSubject());
        $this->assertStringContainsString('/dashboard/invitation?token=', $mail->getTextBody());
        $this->assertStringContainsString('sieben Tage', $mail->getTextBody());
    }

    #[DataProvider('staleStates')]
    public function test_stale_queue_jobs_are_suppressed_at_delivery(string $state): void
    {
        Queue::fake();
        $id = $this->create();
        $job = Queue::pushed(SendQueuedNotifications::class)->first();
        if ($state === 'replaced') {
            $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk();
        } elseif ($state === 'revoked') {
            $this->deleteJson('/api/v1/invitations/'.$id)->assertOk();
        } elseif ($state === 'expired') {
            $this->travel(7)->days();
        } else {
            auth('sanctum')->forgetUser();
            auth('web')->forgetUser();
            $this
                ->withHeader('Origin', 'http://localhost:8080')
                ->withSession(['_token' => 'test'])
                ->withHeader('X-CSRF-TOKEN', 'test')
                ->postJson('/api/v1/invitations/accept', [
                    'token' => $job->notification->token,
                    'name' => 'Recipient',
                    'password' => 'password123',
                    'password_confirmation' => 'password123',
                ])
                ->assertOk();
        }
        $job->handle(app(ChannelManager::class));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public static function staleStates(): array
    {
        return [['replaced'], ['revoked'], ['expired'], ['accepted']];
    }
}
