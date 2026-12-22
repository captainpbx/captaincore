<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use PHPUnit\Framework\TestCase;

final class IdsPollAgentTest extends TestCase
{
    public function testEveryAttemptCountsOnceAndOldLinesAreSkipped(): void
    {
        $agent = dirname(__DIR__, 2) . '/bin/captain-system-agent';
        // Real line shapes from a public box: one SSH try writes three lines, and each
        // SIP request is logged twice and again in a second log file.
        $script = <<<'PY'
import os, pathlib, sys, tempfile, time
os.environ["TZ"] = "UTC"
time.tzset()
with tempfile.TemporaryDirectory() as root:
    os.environ["CAPTAIN_DATADIR"] = root
    ns = {"__name__": "agent", "__file__": sys.argv[1]}
    exec(compile(pathlib.Path(sys.argv[1]).read_text(), "captain-system-agent", "exec"), ns)
ssh = ""
for port in (42832, 42833, 42834):
    ssh += f"""Invalid user admin from 193.24.211.213 port {port}
pam_unix(sshd:auth): check pass; user unknown
pam_unix(sshd:auth): authentication failure; logname= uid=0 euid=0 tty=ssh ruser= rhost=193.24.211.213
Failed password for invalid user admin from 193.24.211.213 port {port} ssh2
"""
ssh += """Failed password for root from 209.99.185.195 port 5100 ssh2
Failed password for root from 209.99.185.195 port 5100 ssh2
Invalid user  from 64.62.197.139 port 24895
Connection closed by invalid user  64.62.197.139 port 24895 [preauth]
Accepted publickey for root from 203.0.113.9 port 31537 ssh2: ED25519 SHA256:x
"""
now = time.mktime(time.strptime("2026 Dec 22 04:51:00", "%Y %b %d %H:%M:%S"))
since = now - 60
req = "NOTICE[1542] res_pjsip/pjsip_distributor.c: Request 'REGISTER' from '<sip:100@64.177.55.242>' failed for '154.38.186.17:5060' (callid: {c}) - {why}"
lines = []
for c in ("a1", "a2"):
    for why in ("No matching endpoint found after 5 tries in 0.6 ms", "Failed to authenticate"):
        lines.append("[Dec 22 04:50:30] " + req.format(c=c, why=why))
lines.append("[Nov 10 18:31:58] " + req.format(c="old", why="Failed to authenticate"))
ast = "\n".join(lines) + "\n" + "\n".join(lines)
rows = {(r["ip"], r["jail"]): r["count"] for r in ns["count_ids_failures"](ssh, ast, since, now)}
want = {("193.24.211.213", "ssh"): 3, ("209.99.185.195", "ssh"): 2, ("64.62.197.139", "ssh"): 1, ("154.38.186.17", "sip_auth"): 2}
if rows != want:
    raise SystemExit(f"got {rows}")
print("ok")
PY;
        $proc = proc_open(['/usr/bin/python3', '-c', $script, $agent], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($proc);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($proc), (string) $err . (string) $out);
        self::assertSame("ok\n", $out);
    }
}
