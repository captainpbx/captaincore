<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use PHPUnit\Framework\TestCase;

final class CustomIncludesAgentTest extends TestCase
{
    public function testIncludeLinesAreAddedOnceAndInTheRightPlace(): void
    {
        $agent = dirname(__DIR__, 2) . '/bin/captain-system-agent';
        $script = <<<'PY'
import pathlib, sys, tempfile
ns = {"__name__": "agent", "__file__": sys.argv[1]}
exec(compile(pathlib.Path(sys.argv[1]).read_text(), "captain-system-agent", "exec"), ns)
with tempfile.TemporaryDirectory() as root:
    etc = pathlib.Path(root)
    gen = pathlib.Path("/gen")
    (etc / "rtp.conf").write_text("; top\n[general]\ndtmftimeout=3000\n")
    (etc / "pjsip.conf").write_text("#tryinclude \"/gen/pjsip_captain.conf\"\n")
    (etc / "indications.conf").write_text("[us]\nring=1\n")
    (etc / "real").write_text("[general]\n")
    (etc / "acl.conf").symlink_to(etc / "real")
    (etc / "rtp.conf").chmod(0o640)
    assert ns["ensure_custom_includes"](etc, gen) == ["pjsip", "rtp", "indications"]
    lines = (etc / "rtp.conf").read_text().splitlines()
    assert lines[1:4] == ["[general]", '#tryinclude "/gen/rtp_custom_general.conf"', "dtmftimeout=3000"], lines
    assert (etc / "rtp.conf").stat().st_mode & 0o777 == 0o640
    assert (etc / "pjsip.conf").read_text().rstrip().endswith('#tryinclude "/gen/pjsip_custom.conf"')
    assert (etc / "indications.conf").read_text().startswith('[general]\n#tryinclude "/gen/indications_custom_general.conf"')
    assert (etc / "real").read_text() == "[general]\n"
    assert ns["ensure_custom_includes"](etc, gen) == []
    # The range of Global SIP must come before the default range: the first value wins.
    ours = '#tryinclude "/gen/rtp_captain.conf"'
    (etc / "rtp.conf").write_text("[general]\nrtpstart=10000\nrtpend=20000\nstrictrtp=yes\n" + ours + "\n")
    assert ns["ensure_custom_includes"](etc, gen) == ["rtp"]
    lines = (etc / "rtp.conf").read_text().splitlines()
    assert lines == ["[general]", '#tryinclude "/gen/rtp_custom_general.conf"', ours, "rtpstart=10000", "rtpend=20000", "strictrtp=yes"], lines
    assert ns["ensure_custom_includes"](etc, gen) == []
# A running Asterisk reads the corrected files. One that does not answer is left alone.
asked = []
ns["run"] = lambda cmd, **_kw: (asked.append(cmd[-1]) or 0, "")
assert ns["reload_after_include_fix"]() is True and asked == ["core waitfullybooted", "core reload"], asked
asked.clear()
ns["run"] = lambda cmd, **_kw: (asked.append(cmd[-1]) or 1, "")
assert ns["reload_after_include_fix"]() is False and asked == ["core waitfullybooted"], asked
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
