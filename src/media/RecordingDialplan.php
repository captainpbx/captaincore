<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Media;

/** MixMonitor path + start apps shared by extension / inbound / outbound / queue / ring group / IVR. */
final class RecordingDialplan
{
    public const MASTER_FOLLOW = 'follow';
    public const MASTER_OFF = 'off';
    public const MASTER_ALWAYS = 'always';

    public function __construct(
        private readonly TenantMediaPaths $paths,
        private readonly RecordingPolicy $policy,
    ) {
    }

    public function ensureDirs(string $tenantId): string
    {
        $root = $this->paths->recordingsDir($tenantId);
        $this->paths->ensureDir($root);
        $month = $root . '/' . date('Y/m');
        $next = $root . '/' . (new \DateTimeImmutable('first day of next month'))->format('Y/m');
        $this->paths->ensureDir($month);
        $this->paths->ensureDir($next);
        $this->paths->allowAsteriskRecord($root);
        $this->paths->allowAsteriskRecord($month);
        $this->paths->allowAsteriskRecord($next);

        return $root;
    }

    public function fileExpr(string $tenantId): string
    {
        return $this->paths->recordingsDir($tenantId) . '/${STRFTIME(${EPOCH},,%Y/%m)}/${CAPTAIN_RECLID}.wav';
    }

    /** Asterisk has no ${LINKEDID} var - empty name became ".wav" and the archive skipped it. */
    public function linkedidApps(): array
    {
        return [
            'Set(CAPTAIN_RECLID=${CHANNEL(linkedid)})',
            'Set(CAPTAIN_RECLID=${IF($["${CAPTAIN_RECLID}" = ""]?${UNIQUEID}:${CAPTAIN_RECLID})})',
        ];
    }

    public function master(string $tenantId): string
    {
        $m = strtolower(trim($this->policy->snapshot($tenantId)->master));

        return in_array($m, [self::MASTER_FOLLOW, self::MASTER_OFF, self::MASTER_ALWAYS], true)
            ? $m
            : self::MASTER_FOLLOW;
    }

    public function willStart(string $tenantId, string $placePolicy): bool
    {
        $master = $this->master($tenantId);
        if ($master === self::MASTER_OFF) {
            return false;
        }
        if ($master === self::MASTER_ALWAYS) {
            return true;
        }
        $place = strtolower(trim($placePolicy));

        return $place === 'yes' || $place === 'always';
    }

    /** Queue MixMonitor / in-queue * features when this call should be recorded or on demand. */
    public function queueRecords(string $tenantId, string $placePolicy): bool
    {
        $master = $this->master($tenantId);
        if ($master === self::MASTER_OFF) {
            return false;
        }
        if ($master === self::MASTER_ALWAYS) {
            return true;
        }
        $place = strtolower(trim($placePolicy));

        return $place === 'always' || $place === 'ondemand';
    }

    /**
     * Dialplan for one place's recording option, after the office master is applied.
     * inherit / never with Use each setting emit nothing so a later extension can still decide.
     */
    public function emitForPolicy(string $tenantId, string $placePolicy): string
    {
        $master = $this->master($tenantId);
        if ($master === self::MASTER_OFF) {
            return " same => n,Set(__CAPTAIN_RECORD=never)\n";
        }
        $place = strtolower(trim($placePolicy));
        if ($master === self::MASTER_ALWAYS || $place === 'yes' || $place === 'always') {
            return $this->emitStart($tenantId);
        }
        if ($place === 'ondemand') {
            return " same => n,Set(__CAPTAIN_RECORD=ondemand)\n"
                . " same => n,Set(__DYNAMIC_FEATURES=pauserec)\n";
        }
        if ($place === 'no') {
            return " same => n,Set(__CAPTAIN_RECORD=no)\n";
        }

        return '';
    }

    /** @return list<string> what callers hear before a recording starts; empty when the organization chose nothing */
    public function noticeApps(string $tenantId): array
    {
        $snap = $this->policy->snapshot($tenantId);
        if ($snap->notice === 'prompt' && $snap->promptPlaybackPath !== null && $snap->promptPlaybackPath !== '') {
            return ['Playback(' . $this->safePath($snap->promptPlaybackPath) . ')'];
        }

        return $snap->notice === 'tone' ? ['Playback(beep)'] : [];
    }

    /** @return list<string> Dialplan apps (no "same => n,") */
    public function startApps(string $tenantId): array
    {
        if ($this->master($tenantId) === self::MASTER_OFF) {
            return [];
        }
        $this->ensureDirs($tenantId);
        $apps = $this->noticeApps($tenantId);
        $apps[] = 'Set(AUDIOHOOK_INHERIT(MixMonitor)=yes)';
        // pauserec is applicationmap (*3). automixmon (*1) is featuremap - needs Dial W/w, not DYNAMIC_FEATURES.
        $apps[] = 'Set(__DYNAMIC_FEATURES=pauserec)';
        foreach ($this->linkedidApps() as $app) {
            $apps[] = $app;
        }
        $mixed = $this->fileExpr($tenantId);
        // MixMonitor is started on the caller channel. r() is audio read from that
        // channel (the caller). t() is audio written to it (the callee). Asterisk
        // inserts silence so the two files stay aligned with the mixed recording.
        // Option D is not used: it writes a raw stereo stream and corrupts .wav.
        $base = $this->paths->recordingsDir($tenantId) . '/${STRFTIME(${EPOCH},,%Y/%m)}/${CAPTAIN_RECLID}';
        $opts = 'br(' . $base . '-in.wav)t(' . $base . '-out.wav)';
        $apps[] = 'MixMonitor(' . $mixed . ',' . $opts . ')';

        return $apps;
    }

    private function safePath(string $path): string
    {
        return str_replace(["\r", "\n", ')', ',', ' ', ';'], '', $path);
    }

    public function emitStart(string $tenantId): string
    {
        if ($this->master($tenantId) === self::MASTER_OFF) {
            return " same => n,Set(__CAPTAIN_RECORD=never)\n";
        }
        $apps = $this->startApps($tenantId);
        if ($apps === []) {
            return '';
        }
        $out = ' same => n,GotoIf($["${MIXMONITOR_FILENAME}" != ""]?+' . (count($apps) + 1) . ")\n";
        foreach ($apps as $app) {
            $out .= ' same => n,' . $app . "\n";
        }

        return $out;
    }
}
