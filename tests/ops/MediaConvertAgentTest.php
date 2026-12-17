<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use PHPUnit\Framework\TestCase;

final class MediaConvertAgentTest extends TestCase
{
    public function testRawPhoneAudioConverts(): void
    {
        if (!is_file('/usr/bin/ffmpeg')) {
            self::markTestSkipped('ffmpeg is not installed');
        }
        $agent = dirname(__DIR__, 2) . '/bin/captain-system-agent';
        $script = <<<'PY'
import os, pathlib, sys, tempfile, wave
with tempfile.TemporaryDirectory() as root:
    os.environ["CAPTAIN_DATADIR"] = root
    os.environ.pop("CAPTAIN_AGENT_DRY_RUN", None)
    ns = {"__name__": "agent", "__file__": sys.argv[1]}
    exec(compile(pathlib.Path(sys.argv[1]).read_text(), "captain-system-agent", "exec"), ns)
    ns["DRY_RUN"] = False
    folder = pathlib.Path(root) / "tenants" / "t" / "moh"
    folder.mkdir(parents=True)
    # One second of audio in each format.
    for name, size in {"ulaw": 8000, "alaw": 8000, "sln": 16000, "sln16": 32000}.items():
        src = folder / ("track." + name)
        src.write_bytes(b"\x55" * size)
        dest = folder / (name + ".wav")
        out = ns["handle_media_convert"]({"src": str(src), "dest": str(dest)}, "1")
        if not out["ok"]:
            raise SystemExit(name + " failed: " + out["error"])
        with wave.open(str(dest)) as audio:
            if audio.getframerate() != 8000 or abs(audio.getnframes() - 8000) > 100:
                raise SystemExit(name + " has the wrong length")
    # A WAV saved under a raw name still has its header and must be read as a WAV.
    (folder / "named.ulaw").write_bytes((folder / "sln16.wav").read_bytes())
    if ns["media_input_args"](folder / "named.ulaw") != []:
        raise SystemExit("header ignored")
print("ok")
PY;
        $proc = proc_open(['/usr/bin/python3', '-c', $script, $agent], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($proc);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($proc), (string) $err);
        self::assertSame("ok\n", $out);
    }
}
