"""Real POSIX pseudo-terminal: selection, scroll, cancellation and stty restoration."""
import fcntl
import json
import os
import pty
import select
import struct
import subprocess
import sys
import termios
import time
from pathlib import Path

root = Path(__file__).resolve().parent

def scenario(keys, status, marker):
    master, slave = pty.openpty()
    fcntl.ioctl(slave, termios.TIOCSWINSZ, struct.pack("HHHH", 24, 100, 0, 0))
    before = termios.tcgetattr(slave)
    env = dict(os.environ, TERM="xterm", LANG="en_US.UTF-8", LC_ALL="en_US.UTF-8")
    env.pop("NO_COLOR", None)
    process = subprocess.Popen(
        ["php", str(root / "terminal-checklist-fixture.php")],
        stdin=slave, stdout=slave, stderr=slave, env=env,
    )
    output = bytearray()
    sent = False
    deadline = time.monotonic() + 15
    try:
        while time.monotonic() < deadline:
            if select.select([master], [], [], 0.1)[0]:
                output.extend(os.read(master, 8192))
            if not sent and b"Ctrl+C: cancel" in output:
                os.write(master, keys)
                sent = True
            if process.poll() is not None:
                while select.select([master], [], [], 0)[0]:
                    output.extend(os.read(master, 8192))
                break
        assert sent, bytes(output)
        assert process.poll() == status, (process.poll(), bytes(output))
        assert marker in output, bytes(output)
        if status == 0 and b"module-12" in marker:
            assert "12/15 · 2 selected".encode() in output, bytes(output)
        after = termios.tcgetattr(slave)
        # Darwin's line discipline sets PENDIN on return to canonical mode.
        # It is kernel-managed state, not an altered persistent setting.
        # Require every other attribute to match, then prove a real canonical
        # input/echo round trip clears PENDIN and restores the entire snapshot.
        expected = before[:]
        if sys.platform == "darwin" and after != before:
            expected[3] |= getattr(termios, "PENDIN", 0x20000000)
        assert after == expected, ("Terminal attributes were not restored", before, after, bytes(output)[-600:])
        probe = b"terminal-restored\n"
        os.write(master, probe)
        assert select.select([slave], [], [], 2)[0], "Canonical input not restored"
        assert os.read(slave, 1024) == probe, "Unexpected pending or missing input"
        assert select.select([master], [], [], 2)[0], "Terminal echo not restored"
        assert b"terminal-restored" in os.read(master, 8192), "Terminal echo not restored"
        assert termios.tcgetattr(slave) == before, "Terminal state did not return to exact snapshot after canonical input"
        assert b"\x1b[?25h" in output, "Cursor was not restored"
    finally:
        if process.poll() is None:
            process.kill()
            process.wait()
        os.close(master)
        os.close(slave)

scenario(b" " + b"\x1b[B" * 11 + b" " + b"\r", 0, b'RESULT:["module-1","module-12"]')
scenario(b"\x03", 130, b"CANCELLED")
scenario(b"\r", 0, b"RESULT:[]")
print("POSIX interactive checklist: OK")
