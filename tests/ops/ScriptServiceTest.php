<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The service that runs AGI scripts, and how the system agent installs it. */
final class ScriptServiceTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function parts(): iterable
    {
        yield 'what a script may ask for' => [<<<'PY'
for good in ['ANSWER', 'GET DATA vm-password 8000 4', 'SET VARIABLE RESULT vip', 'SET VARIABLE CALLERID(name) "Ann B"', 'STREAM FILE beep ""',
             'SAY DIGITS 123 ""', 'GET VARIABLE CALLERID(num)', 'EXEC Playback beep', 'GET FULL VARIABLE ${CALLERID(num)}']:
    ns["check_command"](good)
for bad in ['EXEC System "touch /tmp/x"', 'EXEC AGI x.py', 'EXEC Dial PJSIP/1', 'EXEC Goto a,b,1', 'DATABASE GET a b', 'DATABASE DELTREE a', 'RECORD FILE x wav # 5', 'GOSUB a b 1',
            'SET CONTEXT x', 'SET EXTENSION 1', 'SET PRIORITY 1', 'HANGUP PJSIP/1001-1', 'CHANNEL STATUS PJSIP/1', 'STREAM FILE /etc/passwd ""', 'STREAM FILE ../../x ""',
            'SET VARIABLE SHELL(id) 1', 'SET VARIABLE CAPTAIN_TENANT_SLUG other', 'SET VARIABLE A "${SHELL(id)}"', 'GET FULL VARIABLE ${SHELL(id)}', 'GET VARIABLE SHELL(id)', 'EXEC Playback "http://x/a"', '', 'BOGUS']:
    try:
        ns["check_command"](bad)
    except ns["Refused"]:
        continue
    raise AssertionError("allowed: " + bad)
PY];
        yield 'a script gives its answer or fails' => [<<<'PY'
head = 'import sys\ndef ask(c):\n    print(c, flush=True)\n    return sys.stdin.readline().strip()\ncall = {}\nwhile l := sys.stdin.readline().strip():\n    k, _, v = l.partition(": ")\n    call[k] = v\n'
def code(body, limit=5): return run({"way": "code", "language": "python", "contents": head + body, "limit": limit})
r = code('ask("SET VARIABLE balance 125")\nask("SET VARIABLE RESULT vip" if call["agi_callerid"].endswith("47") else "SET VARIABLE RESULT no")')
assert (r["state"], r["result"], values["balance"]) == ("ok", "vip", "125"), r
r = code('ask("EXEC System id")\nask("SET VARIABLE RESULT past due")' .replace('past due', '\\"past due\\"'))
assert (r["state"], r["result"], r["refused"]) == ("ok", "past_due", 1), r
assert code('ask("SET VARIABLE RESULT a;b")')["result"] == ""
assert code("pass")["state"] == "ok" and code("pass")["result"] == ""
r = code("raise ValueError('broken')")
assert r["state"] == "failed" and any("broken" in x["text"] for x in r["log"]), r
r = code("import time\ntime.sleep(30)", 1)
assert r["state"] == "failed" and r["ms"] < 4000 and "too long" in r["reason"], r
assert run({"way": "code", "language": "cobol", "contents": "x"})["state"] == "failed"
PY];
        yield 'asking for a number' => [<<<'PY'
base = {"min": 4, "max": 4, "tries": 2, "wait": 2, "sound": "beep"}
pins = {"way": "digits", "settings": base | {"check": "list", "codes": ["4321"]}}
assert run(pins, "11114321")["result"] == "ok"
assert run(pins, "1111#2222")["result"] == "wrong"
assert run(pins, "1111")["result"] == "wrong"
r = run(pins, "")
assert r["result"] == "nothing", r
assert "4321" not in str(run(pins, "4321")["log"])
r = run({"way": "digits", "settings": base | {"check": "none"}}, "12#5678")
assert r["result"] == "5678" and values["number"] == "5678", r
PY];
        yield 'web answers' => [<<<'PY'
import io, urllib.error
item = {"way": "web", "secret": "k1", "settings": {"url": "https://crm.example.com/find?p={caller}&o={organization}", "key_name": "X-Api-Key"}}
seen = []
class Answer(io.BytesIO):
    pass
def answer(body, field=""):
    class Opener:
        def open(self, request, timeout):
            seen.append((request.full_url, dict(request.header_items())))
            if isinstance(body, Exception):
                raise body
            return Answer(body)
    ns["OPENER"] = Opener()
    return run(item | {"settings": item["settings"] | {"answer_field": field}})
ns["not_here"] = lambda host: None
ns["read_slowly"] = lambda a, end: a.read()
r = answer(b'{"result": "VIP one", "balance": 125, "CAPTAIN_X": "1", "note": "${SHELL(id)}"}')
assert r["result"] == "VIP_one" and values["balance"] == "125" and "SHELL(id)" in values["note"] and "${" not in values["note"] and "CAPTAIN_X" not in values, (r, values)
assert seen[-1][0] == "https://crm.example.com/find?p=2125550147&o=example" and seen[-1][1].get("X-api-key") == "k1", seen[-1]
assert answer(b'{"customer": {"level": 3}}', "customer.level")["result"] == "3"
assert answer(b"open\nmore")["result"] == "open"
assert answer(b'{"a": 1}')["state"] == "failed"
assert answer(TimeoutError())["reason"] == "The web system took too long."
assert "error 404" in answer(urllib.error.HTTPError("u", 404, "x", {}, None))["reason"]
PY];
        yield 'this server is closed for scripts' => [<<<'PY'
for host in ["localhost", "127.0.0.1", "127.1.2.3", "::1", "0.0.0.0"]:
    r = run({"way": "web", "settings": {"url": f"http://[{host}]/x" if ":" in host else f"http://{host}/x"}})
    assert r["state"] == "failed", (host, r)
PY];
    }

    #[DataProvider('parts')]
    public function testScripts(string $body): void
    {
        $this->python('captain-scripts', <<<'PY'
values = {}
def run(item, digits=""):
    log = ns["Log"]()
    values.clear()
    values.update({"CALLERID(num)": "2125550147", "CAPTAIN_TENANT_SLUG": "example"})
    env = {"agi_callerid": "2125550147", "agi_calleridname": "Ann", "agi_dnid": "100", "agi_uniqueid": "1.1"}
    return ns["perform"]({"id": "x", "limit": 5} | item, ns["Pretend"](digits, values, log), env, log)
PY . "\n" . $body);
    }

    public function testTheAgentInstallsTheServiceOnceAndUpdatesIt(): void
    {
        $this->python('captain-system-agent', <<<'PY'
import os, tempfile
with tempfile.TemporaryDirectory() as root:
    root = pathlib.Path(root)
    calls = []
    active = [3]
    def run(cmd, **more):
        calls.append(" ".join(cmd[1:3]))
        if cmd[1] == "is-active":
            return active[0], ""
        if cmd[1] == "start":
            active[0] = 0
        return 0, ""
    ns["run"] = run
    ns["_chown_app_user"] = lambda path: None
    ns["pwd"] = type("P", (), {"getpwnam": staticmethod(lambda name: name)})
    ns["SYSTEMD_ETC"], ns["SCRIPTS_PROGRAM"], ns["SCRIPTS_LIVE"] = root / "units", root / "lib" / "captain-scripts", root / "scripts"
    assert ns["ensure_script_service"]() == "installed"
    assert "start captain-scripts.socket" in calls and "enable captain-scripts.socket" in calls
    assert sorted(p.name for p in (root / "units").iterdir()) == ["captain-scripts.service", "captain-scripts.socket"]
    assert ns["SCRIPTS_PROGRAM"].stat().st_mode & 0o777 == 0o755
    calls.clear()
    assert ns["ensure_script_service"]() == "ok" and calls == ["is-active captain-scripts.socket"], calls
    ns["SCRIPTS_PROGRAM"].write_text("old")
    assert ns["ensure_script_service"]() == "updated" and calls[-1] == "try-restart captain-scripts.service", calls
PY);
    }

    private function python(string $program, string $body): void
    {
        $file = dirname(__DIR__, 2) . '/bin/' . $program;
        $start = "import pathlib, sys\nns = {'__name__': 'tested', '__file__': sys.argv[1]}\nexec(compile(pathlib.Path(sys.argv[1]).read_text(), sys.argv[1], 'exec'), ns)\n";
        $proc = proc_open(['/usr/bin/python3', '-c', $start . $body . "\nprint('ok')", $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($proc);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($proc), (string) $err);
        self::assertStringEndsWith("ok\n", (string) $out);
    }

    public function testAForbiddenSystemCallDoesNotEndTheScript(): void
    {
        $unit = (string) file_get_contents(dirname(__DIR__, 2) . '/app/systemd/captain-scripts.service');
        // Without this line every Node.js script is killed when it starts.
        self::assertStringContainsString("\nSystemCallErrorNumber=EPERM\n", $unit);
        self::assertStringContainsString("\nSystemCallFilter=~@privileged\n", $unit);
    }
}
