<?php

declare(strict_types=1);

namespace Reskyu\LogSummary;

use Illuminate\Support\ServiceProvider;
use Reskyu\LogSummary\Commands\LogSummaryCommand;

class LogSummaryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                LogSummaryCommand::class,
            ]);
        }
    }
}