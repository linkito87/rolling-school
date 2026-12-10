<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TestModeTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'school.superadmin' => 'boss@example.com', 'school.admins' => ['boss@example.com']]);
        Event::listen(MessageSent::class, fn (MessageSent $e) => $this->sent[] = $e->message);
    }

    public function test_test_mode_diverts_family_emails_to_superadmin(): void
    {
        config(['school.test_mode' => true]);
        User::create(['email' => 'monitor@example.com', 'name' => 'Moni', 'role' => 'monitor']);

        Mail::to('familia@example.com')->send(new Notice('Hola', ['Línea']));
        Mail::to('monitor@example.com')->send(new Notice('Equipo', ['Línea']));

        $this->assertSame('boss@example.com', $this->sent[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('[TEST → familia@example.com]', $this->sent[0]->getSubject());
        $this->assertSame('monitor@example.com', $this->sent[1]->getTo()[0]->getAddress());
        $this->assertStringNotContainsString('TEST', $this->sent[1]->getSubject());
    }

    public function test_without_test_mode_emails_go_to_their_recipient(): void
    {
        config(['school.test_mode' => false]);
        Mail::to('familia@example.com')->send(new Notice('Hola', ['Línea']));
        $this->assertSame('familia@example.com', $this->sent[0]->getTo()[0]->getAddress());
    }
}
