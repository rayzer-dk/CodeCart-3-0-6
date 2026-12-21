#!/usr/bin/env python3
"""Read-only, bounded internal-link audit of public sitemap HTML pages.

No login, cookies, browser actions or form submissions. Only the homepage and
same-origin sitemap-listed URLs are fetched; redirects outside the origin are
rejected. Results describe the sampled graph, not Google's index.
"""
import argparse
from collections import Counter, deque
import csv
from datetime import datetime, timezone
from html.parser import HTMLParser
import json
from pathlib import Path
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urljoin, urlsplit, urlunsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
from urllib.robotparser import RobotFileParser
import xml.etree.ElementTree as ET

AGENT = "CodeCartLinkAudit"
MAX_BYTES = 8 * 1024 * 1024


def normalize(url, base):
    try:
        p = urlsplit(urljoin(base, url.strip()))
        if p.scheme.lower() not in ("http", "https") or not p.hostname or p.username or p.password:
            return None
        port = p.port
        host = p.hostname.lower()
        if ":" in host:
            host = "[" + host + "]"
        if port and port != (443 if p.scheme.lower() == "https" else 80):
            host += ":" + str(port)
        return urlunsplit((p.scheme.lower(), host, p.path or "/", p.query, ""))
    except (ValueError, AttributeError):
        return None


def origin(url):
    p = urlsplit(url)
    return p.scheme, p.netloc


class SameOriginRedirect(HTTPRedirectHandler):
    def __init__(self, allowed):
        self.allowed = allowed

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        target = normalize(newurl, req.full_url)
        if not target or origin(target) != self.allowed:
            raise HTTPError(req.full_url, code, "Cross-origin redirect refused", headers, fp)
        return super().redirect_request(req, fp, code, msg, headers, target)


class Page(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.links = []
        self.canonical = None
        self.canonical_declarations = []
        self.alternates = []
        self.base = None
        self.noindex = False
        self.nofollow = False

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "a" and a.get("href"):
            if "nofollow" not in (a.get("rel") or "").lower().split():
                self.links.append(a["href"])
        elif tag == "base" and a.get("href") and self.base is None:
            self.base = a["href"]
        elif tag == "link" and a.get("href"):
            rel = (a.get("rel") or "").lower().split()
            if "canonical" in rel:
                self.canonical_declarations.append(a["href"])
                if self.canonical is None:
                    self.canonical = a["href"]
            if "alternate" in rel and a.get("hreflang"):
                self.alternates.append((a["hreflang"].strip().lower(), a["href"]))
        elif tag == "meta" and (a.get("name") or "").lower() in ("robots", "googlebot"):
            directives = (a.get("content") or "").lower().replace(",", " ").split()
            self.noindex |= "noindex" in directives or "none" in directives
            self.nofollow |= "nofollow" in directives or "none" in directives


class Fetcher:
    def __init__(self, root, delay, timeout):
        self.allowed = origin(root)
        self.delay = delay
        self.timeout = timeout
        self.opener = build_opener(SameOriginRedirect(self.allowed))
        self.last = 0.0
        self.robots = None

    def fetch(self, url, robots=True):
        if origin(url) != self.allowed:
            raise ValueError("Cross-origin request refused")
        if robots and self.robots is not None and not self.robots.can_fetch(AGENT, url):
            raise PermissionError("Blocked by robots.txt")
        time.sleep(max(0.0, self.delay - (time.monotonic() - self.last)))
        self.last = time.monotonic()
        request = Request(url, headers={"User-Agent": AGENT + "/1.0", "Accept-Encoding": "identity"})
        with self.opener.open(request, timeout=self.timeout) as response:
            final = normalize(response.geturl(), url)
            if not final or origin(final) != self.allowed:
                raise ValueError("Unexpected final URL")
            data = response.read(MAX_BYTES + 1)
            if len(data) > MAX_BYTES:
                raise ValueError("Response exceeds size limit")
            charset = response.headers.get_content_charset() or "utf-8"
            return final, response.headers, data, charset

    def load_robots(self, root):
        parser = RobotFileParser()
        robots_url = urljoin(root, "/robots.txt")
        parser.set_url(robots_url)
        try:
            _, _, data, charset = self.fetch(robots_url, robots=False)
            parser.parse(data.decode(charset, errors="replace").splitlines())
        except HTTPError as exc:
            if exc.code in (404, 410):
                parser.parse([])
            else:
                raise RuntimeError("robots.txt unavailable: HTTP " + str(exc.code)) from exc
        self.robots = parser
        crawl_delay = parser.crawl_delay(AGENT)
        if crawl_delay is not None:
            self.delay = max(self.delay, float(crawl_delay))


def sitemap_entries(data):
    doc = ET.fromstring(data)
    kind = doc.tag.rsplit("}", 1)[-1]
    if kind not in ("sitemapindex", "urlset"):
        raise ValueError("Unexpected sitemap document")
    entries = []
    for child in doc:
        expected = "sitemap" if kind == "sitemapindex" else "url"
        if child.tag.rsplit("}", 1)[-1] != expected:
            continue
        for item in child:
            if item.tag.rsplit("}", 1)[-1] == "loc" and item.text:
                entries.append(item.text.strip())
                break
    return kind, entries


def load_sitemaps(fetcher, first, root, max_urls):
    todo = deque(first)
    seen = set()
    urls = set()
    issues = []
    truncated = False
    while todo:
        sitemap = todo.popleft()
        if sitemap in seen:
            continue
        if len(seen) >= 100:
            truncated = True
            break
        seen.add(sitemap)
        try:
            final, _, data, _ = fetcher.fetch(sitemap)
            kind, entries = sitemap_entries(data)
            for raw in entries:
                target = normalize(raw, final)
                if not target or origin(target) != origin(root):
                    issues.append({"url": raw, "reason": "foreign_or_invalid_sitemap_url"})
                    continue
                if kind == "sitemapindex":
                    if target not in seen and len(todo) < 100:
                        todo.append(target)
                    elif target not in seen:
                        truncated = True
                elif len(urls) < max_urls:
                    urls.add(target)
                elif target not in urls:
                    truncated = True
        except (HTTPError, URLError, ValueError, ET.ParseError, OSError) as exc:
            issues.append({"url": sitemap, "reason": "sitemap_error", "detail": str(exc)})
    return urls, issues, truncated


def seo_observations(url, page, pages):
    """HTML-only hints: never infer a conflict from an unfetched target."""
    if page.get("status") != "ok":
        return []
    hints = set()
    declarations = set(page.get("canonicals", []))
    alternates = page.get("alternates", [])
    if len(declarations) > 1:
        hints.add("multiple_canonicals")
    grouped = {}
    for language, target in alternates:
        grouped.setdefault(language, set()).add(target)
    if any(len(values) > 1 for values in grouped.values()):
        hints.add("duplicate_hreflang")
    alternate_urls = {target for _, target in alternates}
    if alternates and url not in alternate_urls:
        hints.add("missing_hreflang_self")
    for target in alternate_urls - {url}:
        other = pages.get(target)
        if not other or other.get("status") != "ok":
            continue
        if url not in {href for _, href in other.get("alternates", [])}:
            hints.add("missing_hreflang_return")
        if other.get("canonicals") and target not in set(other["canonicals"]):
            hints.add("canonical_hreflang_conflict")
    return sorted(hints)


def graph_report(root, targets, pages, incomplete):
    # A self-link never counts as an incoming link.
    incoming = Counter()
    edges = {}
    for url, page in pages.items():
        edges[url] = set(page["links"]) - {url}
        for target in edges[url]:
            incoming[target] += 1
    reachable = set()
    todo = deque([root])
    while todo:
        url = todo.popleft()
        if url in reachable:
            continue
        reachable.add(url)
        todo.extend(edges.get(url, set()) - reachable)
    rows = []
    for url in sorted(set(targets) | {root}):
        page = pages.get(url)
        if page is None:
            status = "not_checked"
        elif page["status"] != "ok":
            status = page["status"]
        elif page["noindex"]:
            status = "noindex"
        elif page["canonical"] != url:
            status = "noncanonical"
        elif url == root:
            status = "homepage"
        elif incoming[url] == 0:
            status = "possible_orphan"
        elif url not in reachable:
            status = "not_reached_from_home_in_sample"
        else:
            status = "linked"
        rows.append({"url": url, "status": status, "incoming_sample": incoming[url],
                     "reachable_in_sample": url in reachable,
                     "canonical": (page or {}).get("canonical", ""),
                     "detail": (page or {}).get("detail", ""),
                     "observations": seo_observations(url, page or {}, pages)})
    return {"scope": "homepage_and_sampled_sitemap_pages", "root": root,
            "generated_at": datetime.now(timezone.utc).isoformat(),
            "observations_version": 1, "incomplete": incomplete,
            "sitemap_urls": len(targets), "checked_pages": len(pages),
            "counts": dict(Counter(row["status"] for row in rows)), "pages": rows}


def audit(args):
    root = normalize(args.site, args.site)
    if not root or urlsplit(root).query:
        raise ValueError("Provide an HTTP(S) homepage without query parameters")
    maps = [normalize(x, root) for x in args.sitemap] or [urljoin(root, "/sitemap.xml")]
    if any(not x or origin(x) != origin(root) for x in maps):
        raise ValueError("Sitemaps must be on the selected origin")
    fetcher = Fetcher(root, max(0.5, args.delay), args.timeout)
    fetcher.load_robots(root)
    targets, issues, truncated = load_sitemaps(fetcher, maps, root, args.max_sitemap_urls)
    if not targets:
        raise RuntimeError("No sitemap page URLs found; check the sitemap path and robots.txt")
    urls = [root] + sorted(targets - {root})
    incomplete = truncated or bool(issues) or len(urls) > args.max_pages
    pages = {}
    for url in urls[:args.max_pages]:
        try:
            final, headers, data, charset = fetcher.fetch(url)
            if headers.get_content_type() not in ("text/html", "application/xhtml+xml"):
                pages[url] = {"status": "not_html", "links": [], "detail": headers.get_content_type()}
                continue
            parser = Page()
            parser.feed(data.decode(charset, errors="replace"))
            parser.close()
            base = normalize(parser.base or final, final) or final
            canonical = normalize(parser.canonical or final, base) or final
            directives = (headers.get("X-Robots-Tag", "") or "").lower().replace(",", " ").split()
            noindex = parser.noindex or "noindex" in directives or "none" in directives
            nofollow = parser.nofollow or "nofollow" in directives or "none" in directives
            links = set()
            if not nofollow:
                for href in parser.links:
                    target = normalize(href, base)
                    if target and origin(target) == origin(root):
                        links.add(target)
            canonicals = sorted({target for value in parser.canonical_declarations
                                 if (target := normalize(value, base))})
            alternates = sorted({(lang, target) for lang, value in parser.alternates
                                 if (target := normalize(value, base))})
            pages[url] = {"status": "redirect" if final != url else "ok",
                          "canonical": canonical, "links": sorted(links),
                          "canonicals": canonicals, "alternates": alternates,
                          "noindex": noindex, "detail": ""}
        except (HTTPError, URLError, OSError, ValueError, LookupError) as exc:
            incomplete = True
            pages[url] = {"status": "blocked" if isinstance(exc, PermissionError) else "fetch_error",
                          "links": [], "detail": str(exc)}
    report = graph_report(root, targets, pages, incomplete)
    report["sitemap_issues"] = issues
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site", required=True, help="Homepage URL")
    parser.add_argument("--sitemap", action="append", default=[], help="Repeat for multiple sitemap URLs")
    parser.add_argument("--max-pages", type=int, default=500)
    parser.add_argument("--max-sitemap-urls", type=int, default=20000)
    parser.add_argument("--delay", type=float, default=0.5)
    parser.add_argument("--timeout", type=float, default=20)
    parser.add_argument("--output", type=Path, default=Path("relation-link-audit"))
    args = parser.parse_args()
    if not 1 <= args.max_pages <= 20000 or not 1 <= args.max_sitemap_urls <= 200000 or not 1 <= args.timeout <= 120:
        parser.error("Page count, sitemap size or timeout outside allowed bounds")
    report = audit(args)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.with_suffix(".json").open("w", encoding="utf-8") as file:
        json.dump(report, file, ensure_ascii=False, indent=2)
    with args.output.with_suffix(".csv").open("w", encoding="utf-8-sig", newline="") as file:
        writer = csv.DictWriter(file, fieldnames=["url", "status", "incoming_sample", "reachable_in_sample", "canonical", "detail", "observations"])
        writer.writeheader()
        for row in report["pages"]:
            # Prevent spreadsheet formula interpretation of untrusted text.
            writer.writerow({key: "'" + value if isinstance(value, str) and value.startswith(("=", "+", "-", "@", "\t", "\r")) else ", ".join(value) if key == "observations" else value for key, value in row.items()})
    print(json.dumps({key: value for key, value in report.items() if key != "pages"}, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
