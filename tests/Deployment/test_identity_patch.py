"""Exercise the public-only patch with fake credentials, never the real .env."""
import importlib.util
import os
from pathlib import Path
import stat
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'deployment/fix-site-identity.py'
SPEC = importlib.util.spec_from_file_location('identity_patch', SCRIPT)
MODULE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(MODULE)


class IdentityPatchTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='sw-identity-test-')
        self.addCleanup(self.temp.cleanup)
        self.path = Path(self.temp.name) / '.env'
        self.credentials = b'APP_KEY=base64:FAKE_TEST_ONLY\nDB_PASSWORD="TEST $\\ & | password"\nRESEND_API_KEY=test_secret\nMETA_CAPI_ACCESS_TOKEN=test_token\n'
        self.original = self.credentials + b'SITE_ADDRESS="645 Conklin Road, Binghamton, NY 13903, USA"\nexport SITE_CITY = Binghamton\nSITE_CITY=Binghamton\nSITE_MAPS_EMBED_URL="https://www.google.com/maps?q=42.1008278,-75.8591742&output=embed"\n'
        self.path.write_bytes(self.original)
        self.path.chmod(0o640)

    def test_dry_run_does_not_mutate_or_create_backup_or_print_values(self):
        result = subprocess.run(['python3', str(SCRIPT), str(self.path)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(self.path.read_bytes(), self.original)
        self.assertEqual(list(self.path.parent.glob('.env.identity-backup-*')), [])
        for secret in ['test_secret', 'test_token', 'FAKE_TEST_ONLY', 'password', 'Binghamton']:
            self.assertNotIn(secret, result.stdout + result.stderr)

    def test_apply_is_idempotent_backs_up_with_0600_and_preserves_credentials(self):
        backup_dir = self.path.parent / 'protected'
        backup_dir.mkdir(mode=0o700)
        changed, backup = MODULE.patch_env(self.path, True, backup_dir)
        self.assertTrue(changed)
        self.assertEqual(Path(backup).read_bytes(), self.original)
        self.assertEqual(stat.S_IMODE(Path(backup).stat().st_mode), 0o600)
        self.assertEqual(stat.S_IMODE(self.path.stat().st_mode), 0o640)
        updated = self.path.read_bytes()
        self.assertTrue(updated.startswith(self.credentials))
        self.assertEqual(updated.count(b'SITE_CITY='), 1)
        for old in [b'Binghamton', b'13903', b'645 Conklin', b'42.1008278', b'-75.8591742']:
            self.assertNotIn(old, updated)
        for key, value in MODULE.APPROVED.items():
            self.assertIn(f'{key}="{value}"\n'.encode(), updated)
        inode = self.path.stat().st_ino
        self.assertEqual(MODULE.patch_env(self.path, True, backup_dir), ([], None))
        self.assertEqual(self.path.stat().st_ino, inode)
        self.assertEqual(len(list(backup_dir.iterdir())), 1)

    def test_crlf_and_unrelated_multiline_secrets_are_preserved(self):
        self.path.write_bytes(b'SECRET="test\r\nmultiline"\r\nSITE_CITY=Binghamton\r\n')
        MODULE.patch_env(self.path, True)
        self.assertTrue(self.path.read_bytes().startswith(b'SECRET="test\r\nmultiline"\r\n'))
        self.assertIn(b'SITE_CITY="Bolivar"\r\n', self.path.read_bytes())

    def test_unsafe_files_and_multiline_site_values_fail_closed_without_leakage(self):
        linked = self.path.parent / 'linked'
        linked.symlink_to(self.path)
        with self.assertRaises(ValueError):
            MODULE.patch_env(linked, True)
        hardlink = self.path.parent / 'hardlink'
        os.link(self.path, hardlink)
        with self.assertRaises(ValueError):
            MODULE.patch_env(hardlink, True)
        hardlink.unlink()
        self.path.write_bytes(b'SITE_ADDRESS="private-test-address\nunclosed"\n')
        result = subprocess.run(['python3', str(SCRIPT), str(self.path), '--apply'], capture_output=True, text=True)
        self.assertEqual(result.returncode, 1)
        self.assertNotIn('private-test-address', result.stdout + result.stderr)
        self.assertEqual(list(self.path.parent.glob('.env.identity-backup-*')), [])


if __name__ == '__main__':
    unittest.main()
