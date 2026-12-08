<?php

declare(strict_types=1);

namespace Reskyu\LogSummary;

use SplFileObject;

class LogParser
{
    private const HEADER_PATTERN = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+([a-zA-Z0-9_-]+)\.([A-Z]+):\s+(.*)$/';

    /**
     * @return array<int, array{
     *     level: string,
     *     message: string,
     *     location: string,
     *     count: int,
     *     last_seen: string
     * }>
     */
    public function parseFile(
        string $filePath,
        ?string $level = null,
        ?string $datePrefix = null,
        int $limit = 15
    ): array {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return [];
        }

        $grouped = [];
        $currentEntry = null;

        $file = new SplFileObject($filePath, 'r');

        while (! $file->eof()) {
            $line = rtrim((string) $file->fgets(), "\r\n");

            if ($line === '') {
                continue;
            }

            if (preg_match(self::HEADER_PATTERN, $line, $matches)) {
                if ($currentEntry !== null) {
                    $this->recordEntry($grouped, $currentEntry, $level, $datePrefix);
                }

                $currentEntry = [
                    'timestamp' => $matches[1],
                    'level' => strtoupper($matches[3]),
                    'raw_message' => $matches[4],
                    'trace_lines' => [],
                ];
            } elseif ($currentEntry !== null) {
                $currentEntry['trace_lines'][] = $line;
            }
        }

        if ($currentEntry !== null) {
            $this->recordEntry($grouped, $currentEntry, $level, $datePrefix);
        }

        usort($grouped, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_slice($grouped, 0, $limit);
    }

    /**
     * @param array<string, array{level: string, message: string, location: string, count: int, last_seen: string}> $grouped
     * @param array{timestamp: string, level: string, raw_message: string, trace_lines: array<int, string>} $entry
     */
    private function recordEntry(array &$grouped, array $entry, ?string $levelFilter, ?string $datePrefix): void
    {
        if ($levelFilter !== null && $entry['level'] !== strtoupper($levelFilter)) {
            return;
        }

        if ($datePrefix !== null && ! str_starts_with($entry['timestamp'], $datePrefix)) {
            return;
        }

        $cleanMessage = $this->extractCleanMessage($entry['raw_message']);
        $location = $this->extractLocation($entry['raw_message'], $entry['trace_lines']);
        $normalizedKey = $entry['level'] . '|' . $this->normalizeMessage($cleanMessage) . '|' . $location;

        if (! isset($grouped[$normalizedKey])) {
            $grouped[$normalizedKey] = [
                'level' => $entry['level'],
                'message' => $cleanMessage,
                'location' => $location,
                'count' => 0,
                'last_seen' => $entry['timestamp'],
            ];
        }

        $grouped[$normalizedKey]['count']++;

        if ($entry['timestamp'] > $grouped[$normalizedKey]['last_seen']) {
            $grouped[$normalizedKey]['last_seen'] = $entry['timestamp'];
        }
    }

    private function extractCleanMessage(string $rawMessage): string
    {
        $jsonStart = strpos($rawMessage, ' {"');
        $message = $jsonStart !== false ? substr($rawMessage, 0, $jsonStart) : $rawMessage;

        return trim($message);
    }

    /**
     * @param array<int, string> $traceLines
     */
    private function extractLocation(string $rawMessage, array $traceLines): string
    {
        if (preg_match('/ at ([^\s\)]+\.php):(\d+)/', $rawMessage, $matches)) {
            return basename($matches[1]) . ':' . $matches[2];
        }

        foreach ($traceLines as $line) {
            if (preg_match('/^#0\s+([^\(]+\.php)\((\d+)\):/', $line, $matches)) {
                return basename($matches[1]) . ':' . $matches[2];
            }
        }

        return '-';
    }

    private function normalizeMessage(string $message): string
    {
        $normalized = (string) preg_replace(
            '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i',
            '{uuid}',
            $message
        );

        return (string) preg_replace('/\b\d+\b/', '{id}', $normalized);
    }
}