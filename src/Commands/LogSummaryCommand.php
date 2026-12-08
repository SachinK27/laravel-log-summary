<?php

declare(strict_types=1);

namespace Reskyu\LogSummary\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Reskyu\LogSummary\LogParser;

class LogSummaryCommand extends Command
{
    protected $signature = 'log:summary
                            {--level= : Filter by log level (e.g. error, warning, critical)}
                            {--today : Only include log entries from today}
                            {--limit=15 : Maximum number of grouped errors to display}
                            {--file= : Specific log file path (defaults to latest in storage/logs)}';

    protected $description = 'Summarize and group duplicate entries from your Laravel log file';

    public function handle(LogParser $parser): int
    {
        $logFile = $this->resolveLogFile();

        if ($logFile === null || ! is_file($logFile)) {
            $this->error('No log file found in storage/logs.');

            return self::FAILURE;
        }

        $level = $this->option('level') ? (string) $this->option('level') : null;
        $datePrefix = $this->option('today') ? now()->format('Y-m-d') : null;
        $limit = max(1, (int) $this->option('limit'));

        $entries = $parser->parseFile($logFile, $level, $datePrefix, $limit);

        $this->info('Log file: ' . basename($logFile));

        if ($entries === []) {
            $this->line('No matching log entries found.');

            return self::SUCCESS;
        }

        $rows = array_map(fn (array $entry): array => [
            $entry['count'],
            $entry['level'],
            Str::limit($entry['message'], 70),
            $entry['location'],
            $entry['last_seen'],
        ], $entries);

        $this->table(
            ['Count', 'Level', 'Message', 'Location', 'Last Seen'],
            $rows
        );

        return self::SUCCESS;
    }

    private function resolveLogFile(): ?string
    {
        $customFile = $this->option('file');

        if (is_string($customFile) && $customFile !== '') {
            return str_starts_with($customFile, '/') || preg_match('/^[A-Za-z]:\\\\/', $customFile)
                ? $customFile
                : base_path($customFile);
        }

        $defaultLog = storage_path('logs/laravel.log');
        if (is_file($defaultLog)) {
            return $defaultLog;
        }

        $files = glob(storage_path('logs/*.log')) ?: [];
        if ($files === []) {
            return null;
        }

        usort($files, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return $files[0];
    }
}