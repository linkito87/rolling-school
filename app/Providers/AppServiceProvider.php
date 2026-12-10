<?php

namespace App\Providers;

use App\Support\MailRecorder;
use App\Support\Settings;
use App\Support\TestMode;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Carbon::setLocale('es');
        Settings::apply();
        Paginator::defaultView('partials.pager');
        Event::listen(MessageSending::class, [TestMode::class, 'handle']);
        Event::listen(MessageSent::class, [MailRecorder::class, 'handle']);
    }
}
