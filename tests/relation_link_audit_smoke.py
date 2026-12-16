import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location("audit", Path(__file__).resolve().parents[1] / "tools/relation_link_audit.py")
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class AuditTest(unittest.TestCase):
    def test_normalization(self):
        self.assertEqual(audit.normalize("../b?a=1#x", "https://example.test/a/c"), "https://example.test/b?a=1")
        self.assertEqual(audit.normalize("https://EXAMPLE.test:443", "https://example.test/"), "https://example.test/")
        self.assertIsNone(audit.normalize("javascript:alert(1)", "https://example.test/"))
        self.assertIsNone(audit.normalize("https://u:p@example.test/", "https://example.test/"))

    def test_parser(self):
        p = audit.Page()
        p.feed('<link rel="canonical" href="/a"><link rel="alternate" href="/fr"><a href="/b">B</a><a href="/c" rel="nofollow">C</a><meta name="robots" content="noindex, follow">')
        self.assertEqual(p.links, ["/b"])
        self.assertEqual(p.canonical, "/a")
        self.assertTrue(p.noindex)
        self.assertFalse(p.nofollow)

    def test_sitemap(self):
        self.assertEqual(audit.sitemap_entries(b'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.test/a</loc></url></urlset>'), ("urlset", ["https://example.test/a"]))

    def test_graph(self):
        h = "https://example.test/"
        def page(url, links=(), noindex=False, canonical=None):
            return {"status": "ok", "links": links, "noindex": noindex, "canonical": canonical or url}
        a, b, c, d, e = (h + x for x in "abcde")
        report = audit.graph_report(h, {h,a,b,c,d,e}, {
            h: page(h, [a]),
            a: page(a, [a]),
            b: page(b, [b]),
            c: page(c, [d]),
            d: page(d, [c]),
        }, True)
        statuses = {row["url"]: row["status"] for row in report["pages"]}
        self.assertEqual(statuses[a], "linked")
        self.assertEqual(statuses[b], "possible_orphan")
        self.assertEqual(statuses[c], "not_reached_from_home_in_sample")
        self.assertEqual(statuses[d], "not_reached_from_home_in_sample")
        self.assertEqual(statuses[e], "not_checked")
        self.assertTrue(report["incomplete"])


if __name__ == "__main__":
    unittest.main()
