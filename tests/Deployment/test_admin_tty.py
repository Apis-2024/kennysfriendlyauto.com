"""Real local PTY acceptance; SQLite only, no SSH or production account writes."""
import os
from pathlib import Path
import pty
import select
import shutil
import signal
import sqlite3
import subprocess
import tempfile
import termios
import time
import unittest


ROOT = Path(__file__).resolve().parents[2]
PHP = shutil.which('php')


@unittest.skipUnless(PHP and (ROOT/'vendor/autoload.php').is_file(), 'PHP and Composer dependencies required')
class AdminTtyTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix='sw-admin-tty-')
        self.addCleanup(self.tmp.cleanup)
        self.database = Path(self.tmp.name)/'database.sqlite'
        self.database.touch()
        self.env = {
            **os.environ,
            'APP_ENV': 'testing',
            'APP_KEY': 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'DB_CONNECTION': 'sqlite',
            'DB_DATABASE': str(self.database),
            'DB_URL': '',
            'CACHE_STORE': 'array',
            'SESSION_DRIVER': 'array',
            'MAIL_MAILER': 'array',
            'QUEUE_CONNECTION': 'sync',
            'META_CAPI_ENABLED': 'false',
        }
        result = subprocess.run([PHP, 'artisan', 'migrate', '--force', '--no-interaction'], cwd=ROOT, env=self.env, text=True, capture_output=True, timeout=30)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.master, slave = pty.openpty()
        self.proc = subprocess.Popen([PHP, 'artisan', 'app:create-admin-user', '--no-ansi'], cwd=ROOT, env=self.env, stdin=slave, stdout=slave, stderr=slave, start_new_session=True)
        os.close(slave)
        self.addCleanup(os.close, self.master)
        self.addCleanup(self.stop)
        self.output = b''

    def stop(self):
        if self.proc.poll() is None:
            self.proc.kill()
            self.proc.wait(timeout=5)

    def read_available(self, timeout=0.1):
        if select.select([self.master], [], [], timeout)[0]:
            try:
                self.output += os.read(self.master, 65536)
            except OSError:
                pass

    def answer(self, prompt, answer, hidden=False):
        start = len(self.output)
        deadline = time.monotonic()+10
        while time.monotonic() < deadline:
            self.read_available()
            found = prompt.encode() in self.output[start:]
            echo_off = not (termios.tcgetattr(self.master)[3] & termios.ECHO)
            if found and (not hidden or echo_off):
                os.write(self.master, answer.encode()+b'\n')
                return
            if self.proc.poll() is not None:
                break
        self.fail('Prompt was not ready with the expected echo mode: '+prompt+'; output='+repr(self.output))

    def finish(self):
        deadline = time.monotonic()+10
        while self.proc.poll() is None and time.monotonic() < deadline:
            self.read_available()
        self.assertIsNotNone(self.proc.poll(), 'Command did not terminate')
        self.read_available()
        return self.output.decode(errors='replace')

    def test_password_and_confirmation_are_hidden_in_a_real_terminal(self):
        password = 'Tty-only-test-secret-893!'
        self.answer('Name', 'Local TTY Admin')
        self.answer('Email', 'tty@example.test')
        self.answer('Password', password, hidden=True)
        self.answer('Confirm password', password, hidden=True)
        output = self.finish()
        self.assertEqual(self.proc.returncode, 0, output)
        self.assertIn('Admin user created successfully.', output)
        self.assertNotIn(password, output)
        with sqlite3.connect(self.database) as connection:
            rows = connection.execute('SELECT email, password FROM users').fetchall()
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0][0], 'tty@example.test')
        self.assertNotEqual(rows[0][1], password)
        self.assertTrue(rows[0][1].startswith(('$2y$', '$argon2')))

    def test_cancelling_at_the_password_prompt_creates_no_account(self):
        self.answer('Name', 'Cancelled Admin')
        self.answer('Email', 'cancelled@example.test')
        deadline = time.monotonic()+10
        while b'Password' not in self.output and time.monotonic() < deadline:
            self.read_available()
        self.assertIn(b'Password', self.output)
        self.proc.send_signal(signal.SIGINT)
        self.finish()
        self.assertNotEqual(self.proc.returncode, 0)
        with sqlite3.connect(self.database) as connection:
            self.assertEqual(connection.execute('SELECT COUNT(*) FROM users').fetchone()[0], 0)


if __name__ == '__main__':
    unittest.main(verbosity=2)
