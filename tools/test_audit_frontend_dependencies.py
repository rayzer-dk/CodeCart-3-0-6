#!/usr/bin/env python3
import unittest
from audit_frontend_dependencies import ROOT, inventory, compare

class FrontendAuditTest(unittest.TestCase):
    def test_real_inventory(self):
        components, unknown = inventory(ROOT)
        self.assertFalse(unknown)
        entries = {(item["name"], item["version"]): item for item in components}
        self.assertIn(("jquery", "3.8.0"), entries)
        self.assertIn(("jquery", "3.7.1"), entries)
        self.assertNotIn(("jquery", "2.1.1"), entries)
        self.assertEqual(len(entries[("jquery", "3.8.0")]["files"]), 3)
        self.assertEqual(len(entries[("bootstrap", "3.4.1")]["files"]), 6)
        self.assertIn(("codemirror", "5.65.21"), entries)
        self.assertIn(("sortablejs", "1.15.7"), entries)
        if (ROOT / 'upload/admin/view/javascript/editor/ckeditor5/v49.2.1/SHA256.json').is_file():
            self.assertIn(('ckeditor5', '49.2.1'), entries)
        for item in components:
            for file in item["files"]:
                self.assertRegex(file["sha256"], r"^[0-9a-f]{64}$")
    def test_advisory_results(self):
        packages = [{"name":"a"}, {"name":"b"}]
        compare(packages, {"results":[{"vulns":[{"id":"GHSA-example"},{"id":"GHSA-example"}]}, {}]})
        self.assertEqual(packages[0]["advisories"], ["GHSA-example"])
        self.assertEqual(packages[0]["status"], "review-upstream-advisory")
        self.assertEqual(packages[1]["status"], "none-reported-by-osv")
        with self.assertRaises(ValueError):
            compare(packages, {"results":[{}]})
        with self.assertRaises(ValueError):
            compare(packages, {"results":[{}, {"vulns":[{}]}]})
        with self.assertRaises(ValueError):
            compare(packages, {"results":[{}, {"next_page_token":"next"}]})

if __name__ == "__main__":
    unittest.main()
