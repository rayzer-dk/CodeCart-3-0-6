import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location("audit", Path(__file__).resolve().parents[1] / "tools/relation_link_audit.py")
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class CrawlMetadataTest(unittest.TestCase):
    def test_parser(self):
        p = audit.Page()
        p.feed('<link rel="canonical" href="/a"><link rel="canonical" href="/b"><link rel="alternate" hreflang="EN" href="/a"><link rel="alternate" hreflang="da" href="/da">')
        self.assertEqual(p.canonical, "/a")
        self.assertEqual(p.canonical_declarations, ["/a", "/b"])
        self.assertEqual(p.alternates, [("en", "/a"), ("da", "/da")])

    def test_homepage_without_sitemap_entry(self):
        root = "https://shop.example/"
        target = root + "a"
        pages = {root: {"status": "ok", "canonical": root, "canonicals": [root, target],
                        "alternates": [], "links": [target], "noindex": False},
                 target: {"status": "ok", "canonical": target, "links": [], "noindex": False}}
        report = audit.graph_report(root, {target}, pages, False)
        self.assertEqual(report["sitemap_urls"], 1)
        home = next(row for row in report["pages"] if row["url"] == root)
        self.assertEqual(home["status"], "homepage")
        self.assertEqual(home["observations"], ["multiple_canonicals"])
        self.assertEqual(len(report["pages"]), 2)

    def test_sample(self):
        root = "https://shop.example/"
        a, b, c, d = (root + name for name in "abcd")
        def page(url, canonicals, alternates, status="ok"):
            return {"status": status, "canonical": canonicals[0] if canonicals else url,
                    "canonicals": canonicals, "alternates": alternates, "links": [], "noindex": False}
        pages = {a: page(a, [a, b], [("en", a), ("da", b), ("da", c), ("de", d)]),
                 b: page(b, [a], [("da", b)]),
                 c: page(c, [c], [], "fetch_error")}
        hints = audit.seo_observations(a, pages[a], pages)
        self.assertEqual(set(hints), {"multiple_canonicals","duplicate_hreflang","missing_hreflang_return","canonical_hreflang_conflict"})
        report = audit.graph_report(root, {a,b,c,d}, pages, True)
        self.assertEqual(report["root"], root)
        self.assertEqual(report["observations_version"], 1)
        self.assertTrue(report["incomplete"])
        self.assertNotIn("missing_hreflang_return", audit.seo_observations(c,pages[c],pages))
        self.assertEqual(audit.seo_observations(a,page(a,[a],[("de",d)]),pages),["missing_hreflang_self"])
        self.assertEqual(audit.seo_observations(a,page(a,[a],[("en",a),("de",d)]),pages),[])


if __name__ == "__main__":
    unittest.main()
