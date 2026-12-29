"""Installer safety checks. No network access, root user or system services required."""

import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch


spec = importlib.util.spec_from_file_location("installer", Path(__file__).resolve().parents[1] / "install-vps.py")
installer = importlib.util.module_from_spec(spec)
spec.loader.exec_module(installer)


class InstallerTests(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name)
        self.state = self.root / "state"
        self.state.mkdir(mode=0o700)
        self.enterContext(patch.multiple(installer, STATE=self.state, WEB=self.root / "web"))

    def test_domain_is_safe_for_server_configuration(self):
        self.assertEqual(installer.hostname(" PORTAL.Example.org. "), "portal.example.org")
        for value in ("https://example.org", "localhost", "127.0.0.1", "a b.com", "*.com",
                      "-wrong.org", "a.org/site", "site.org:443", "a\nInclude b.com", "a..org"):
            with self.subTest(value=value), self.assertRaises(SystemExit):
                installer.hostname(value)

    def test_checksum_failure_stops_before_extraction(self):
        (self.state / installer.ARCHIVE).write_bytes(b"damaged")
        with self.assertRaisesRegex(SystemExit, "integrity"):
            installer.download()
        self.assertFalse(installer.WEB.exists())

    def test_configuration_does_not_overwrite_a_file_or_follow_a_link(self):
        config = self.root / "site.conf"
        link = self.root / "alias"
        installer.config(config, "original")
        installer.config(config, "original")
        link.symlink_to(config)
        for target in (config, link):
            with self.assertRaises(SystemExit):
                installer.config(target, "another site")
        self.assertEqual(config.read_text(), "original")

    def check_host(self, *files):
        existing = set(files)
        with patch("platform.freedesktop_os_release", return_value={"ID": "ubuntu", "VERSION_ID": "24.04"}), \
                patch("os.geteuid", return_value=0), patch("shutil.which", return_value="/usr/bin/tool"), \
                patch.object(Path, "is_dir", return_value=True), \
                patch.object(Path, "exists", lambda p: str(p) in existing), \
                patch.object(Path, "is_symlink", return_value=False), \
                patch.object(installer, "run", side_effect=AssertionError("unexpected system command")):
            installer.preflight()

    def test_existing_hosts_are_rejected(self):
        for path in ("/usr/local/cpanel", "/usr/local/psa", "/etc/apache2", "/etc/nginx",
                     "/etc/php", "/var/lib/mysql", "/var/www", str(installer.SITE)):
            with self.subTest(path=path), self.assertRaisesRegex(SystemExit, "fresh VPS"):
                self.check_host(path)

    def test_both_installation_markers_stop_a_repeat_install(self):
        for marker in (installer.WEB / "portal-location.php", self.state / "installed"):
            with self.subTest(marker=marker), self.assertRaisesRegex(SystemExit, "already exists"):
                self.check_host(str(marker))

    def test_unrecognized_state_blocks_setup(self):
        with self.assertRaisesRegex(SystemExit, "Unrecognized setup state"):
            self.check_host(str(self.state))

    def test_other_operating_systems_stop_before_setup(self):
        with patch("platform.freedesktop_os_release", return_value={"ID": "ubuntu", "VERSION_ID": "22.04"}):
            with self.assertRaisesRegex(SystemExit, "24.04"):
                installer.preflight()

    def test_only_loopback_can_open_the_wizard(self):
        site = installer.https_config("portal.example.org")
        self.assertIn('<Files "install.php">\n            Require ip 127.0.0.1 ::1', site)
        self.assertNotIn(str(installer.PRIVATE), site)


if __name__ == "__main__":
    unittest.main()
