<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * next-run calculator for `every:Nm` / `every:Nh` and 5-field cron (UTC).
 */
final class ScheduleParser
{
    public function nextAfter(string $expression, DateTimeImmutable $from): DateTimeImmutable
    {
        $expression = trim($expression);
        if (preg_match('/^every:(\d+)([mh])$/', $expression, $match) === 1) {
            $n = max(1, (int) $match[1]);
            $spec = $match[2] === 'h' ? 'PT' . $n . 'H' : 'PT' . $n . 'M';

            return $from->add(new DateInterval($spec));
        }

        $fields = preg_split('/\s+/', $expression) ?: [];
        if (count($fields) !== 5) {
            throw new InvalidArgumentException('Invalid schedule: ' . $expression);
        }
        [$minute, $hour, $dom, $month, $dow] = $fields;
        $cursor = $from->setTime((int) $from->format('H'), (int) $from->format('i'), 0)
            ->add(new DateInterval('PT1M'));
        $limit = $from->add(new DateInterval('P400D'));
        while ($cursor <= $limit) {
            if (
                $this->fieldMatches($minute, (int) $cursor->format('i'), 0, 59)
                && $this->fieldMatches($hour, (int) $cursor->format('G'), 0, 23)
                && $this->fieldMatches($month, (int) $cursor->format('n'), 1, 12)
                && $this->dayMatches($dom, $dow, $cursor)
            ) {
                return $cursor;
            }
            $cursor = $cursor->add(new DateInterval('PT1M'));
        }

        throw new InvalidArgumentException('No next run for schedule: ' . $expression);
    }

    private function dayMatches(string $dom, string $dow, DateTimeImmutable $at): bool
    {
        $domOk = $this->fieldMatches($dom, (int) $at->format('j'), 1, 31);
        $phpDow = (int) $at->format('w'); // 0 Sun .. 6 Sat
        $dowOk = $this->fieldMatches($dow, $phpDow, 0, 7)
            || ($phpDow === 0 && $this->fieldMatches($dow, 7, 0, 7));
        if ($dom === '*' && $dow === '*') {
            return true;
        }
        if ($dom !== '*' && $dow !== '*') {
            return $domOk || $dowOk;
        }
        if ($dom !== '*') {
            return $domOk;
        }

        return $dowOk;
    }

    private function fieldMatches(string $field, int $value, int $min, int $max): bool
    {
        foreach (explode(',', $field) as $part) {
            $part = trim($part);
            if ($part === '*') {
                return true;
            }
            if (str_starts_with($part, '*/')) {
                $step = max(1, (int) substr($part, 2));
                if (($value - $min) % $step === 0) {
                    return true;
                }
                continue;
            }
            if (str_contains($part, '-')) {
                [$a, $b] = array_map('intval', explode('-', $part, 2));
                if ($value >= $a && $value <= $b) {
                    return true;
                }
                continue;
            }
            if ((int) $part === $value) {
                return true;
            }
        }

        return false;
    }
}
