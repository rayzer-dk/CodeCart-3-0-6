#!/usr/bin/env python3
"""Read-only sampled comparison of Merchant feed, product JSON-LD and price text."""
import argparse
import decimal
import html
import json
from html.parser import HTMLParser
from pathlib import Path
import re
import time
from urllib.parse import urljoin, urlsplit, urlunsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
from urllib.robotparser import RobotFileParser
import xml.etree.ElementTree as ET

NAMESPACE = '{http://base.google.com/ns/1.0}'
MAX_HTML = 3 * 1024 * 1024


def normalized(url):
    p = urlsplit(html.unescape(str(url)))
    return urlunsplit((p.scheme.lower(), p.netloc.lower(), p.path or '/', p.query, ''))


class Page(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.canonical = []
        self.nodes = []
        self.price_text = []
        self.script = None
        self.price_tag = None

    def handle_starttag(self, tag, attrs):
        attr = dict(attrs)
        if tag == 'link' and 'canonical' in (attr.get('rel') or '').lower().split():
            self.canonical.append(attr.get('href') or '')
        if tag == 'script' and (attr.get('type') or '').lower() == 'application/ld+json':
            self.script = []
        if 'ccp-product-price' in (attr.get('class') or '').split() and self.price_tag is None:
            if 'hidden' not in attr and 'display:none' not in (attr.get('style') or '').replace(' ', '').lower():
                self.price_tag = tag
                self.price_text.append('')

    def handle_data(self, data):
        if self.script is not None:
            self.script.append(data)
        if self.price_tag is not None:
            self.price_text[-1] += data

    def handle_endtag(self, tag):
        if tag == 'script' and self.script is not None:
            try:
                self.nodes.append(json.loads(''.join(self.script)))
            except (ValueError, RecursionError):
                pass
            self.script = None
        if tag == self.price_tag:
            self.price_tag = None


def objects(node):
    if isinstance(node, dict):
        yield node
        for value in node.values():
            if isinstance(value, (dict, list)):
                yield from objects(value)
    elif isinstance(node, list):
        for value in node:
            yield from objects(value)


def typ(node, kind):
    value = node.get('@type', [])
    return kind in (value if isinstance(value, list) else [value])


def amount(value):
    try:
        result = decimal.Decimal(str(value))
        return result if result.is_finite() else None
    except decimal.InvalidOperation:
        return None


def displayed_amount(text):
    values = re.findall(r'(?<!\d)\d[\d.,\s\u00a0\u202f]*', text)
    if len(values) != 1:
        return None
    value = re.sub(r'\s+', '', values[0]).rstrip('.,')
    if ',' in value and '.' in value:
        last = ',' if value.rfind(',') > value.rfind('.') else '.'
        value = value.replace('.' if last == ',' else ',', '').replace(last, '.')
    elif ',' in value or '.' in value:
        delimiter = ',' if ',' in value else '.'
        parts = value.split(delimiter)
        if len(parts) == 2 and len(parts[-1]) in (1, 2):
            value = '.'.join(parts)
        elif len(parts) > 2 and all(len(p) == 3 for p in parts[1:]):
            value = ''.join(parts)
        else:
            return None  # Ambiguous decimal/grouping separator.
    return amount(value)


def compare(item, source):
    page = Page()
    page.feed(source)
    mismatches, unknown = [], []
    url = normalized(item['url'])
    canonicals = {normalized(urljoin(url, c)) for c in page.canonical if c}
    if not canonicals:
        unknown.append('canonical')
    elif canonicals != {url}:
        mismatches.append('canonical')
    nodes = list(objects(page.nodes))
    products = [n for n in nodes if typ(n, 'Product') and n.get('offers') and normalized(urljoin(url, n.get('url') or n.get('@id') or 'invalid')) == url]
    if not products:
        unknown.append('product_schema')
    price_field = (item.get('sale_price') or item.get('price') or '').split()
    expected_price = amount(price_field[0]) if len(price_field) == 2 else None
    expected_currency = price_field[1] if len(price_field) == 2 else ''
    availability = {'in_stock':'InStock','out_of_stock':'OutOfStock','backorder':'BackOrder','preorder':'PreOrder'}.get(item.get('availability'))
    if expected_price is None or not expected_currency:
        unknown.append('feed_price')
    if products:
        for product in products:
            offers = product['offers'] if isinstance(product['offers'], list) else [product['offers']]
            for offer in offers:
                if not isinstance(offer, dict) or not typ(offer, 'Offer'):
                    unknown.append('offer'); continue
                if expected_price is not None:
                    actual = amount(offer.get('price'))
                    if actual is None:
                        unknown.append('schema_price')
                    elif actual != expected_price:
                        mismatches.append('price')
                if expected_currency:
                    if not offer.get('priceCurrency'):
                        unknown.append('schema_currency')
                    elif offer['priceCurrency'] != expected_currency:
                        mismatches.append('currency')
                if availability:
                    if not offer.get('availability'):
                        unknown.append('schema_availability')
                    elif str(offer['availability']).rsplit('/', 1)[-1] != availability:
                        mismatches.append('availability')
            if item.get('gtin'):
                gtins = {str(product[k]) for k in ('gtin','gtin8','gtin12','gtin13','gtin14') if product.get(k)}
                if not gtins: unknown.append('schema_gtin')
                elif gtins != {item['gtin']}: mismatches.append('gtin')
            if item.get('item_group_id'):
                if not product.get('inProductGroupWithID'): unknown.append('schema_group')
                elif str(product['inProductGroupWithID']) != item['item_group_id']: mismatches.append('group')
    visible = displayed_amount(page.price_text[0]) if len(page.price_text) == 1 else None
    if visible is None or expected_price is None:
        unknown.append('visible_price')
    elif visible != expected_price:
        mismatches.append('visible_price')
    return {'id':item['id'],'url':item['url'],'status':'mismatch' if mismatches else ('unverified' if unknown else 'match'),
            'mismatches':sorted(set(mismatches)),'unverified':sorted(set(unknown)),'visible_price_text':page.price_text[:1]}


class SameOrigin(HTTPRedirectHandler):
    def __init__(self, base):
        self.origin = self.get_origin(base)

    @staticmethod
    def get_origin(url):
        parts = urlsplit(url)
        return (parts.scheme.lower(), parts.hostname, parts.port or 443)

    def allowed(self, url):
        parts = urlsplit(url)
        return parts.scheme == 'https' and not parts.username and not parts.password and self.get_origin(url) == self.origin

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not self.allowed(newurl):
            raise ValueError('Cross-origin redirect refused')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--feed', required=True, type=Path, help='Downloaded Merchant XML file')
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument('--html-dir', type=Path, help='Directory of product-ID.html snapshots')
    source.add_argument('--site', help='Explicitly authorized HTTPS store or staging origin')
    parser.add_argument('--limit', type=int, default=20, choices=range(1,51), metavar='1..50')
    args = parser.parse_args()
    guard = SameOrigin(args.site) if args.site else None
    opener = build_opener(guard) if guard else None
    robot = RobotFileParser()
    agent = 'CodeCartMerchantAudit/1.0'
    def download(url):
        if not guard.allowed(url): raise ValueError('Non-store URL refused')
        with opener.open(Request(url, headers={'User-Agent':agent}), timeout=15) as response:
            raw = response.read(MAX_HTML+1)
            if len(raw)>MAX_HTML: raise ValueError('Response too large')
            return raw.decode(response.headers.get_content_charset() or 'utf-8',errors='replace')
    if args.site:
        robots_url = urljoin(args.site,'/robots.txt')
        try: robot.parse(download(robots_url).splitlines())
        except Exception as error: parser.error('Unable to verify robots.txt: '+str(error))
    report = []
    for _, node in ET.iterparse(args.feed, events=('end',)):
        if node.tag != 'item': continue
        item = {'id':node.findtext(NAMESPACE+'id',''),'url':node.findtext('link','')}
        item.update({k:node.findtext(NAMESPACE+k,'') for k in ('price','sale_price','availability','gtin','item_group_id')})
        try:
            if args.html_dir:
                if not re.fullmatch(r'[0-9]+',item['id']): raise ValueError('Invalid snapshot ID')
                file = args.html_dir / (item['id']+'.html')
                if file.stat().st_size>MAX_HTML: raise ValueError('Snapshot too large')
                source_html = file.read_text(encoding='utf-8')
            else:
                if not guard.allowed(item['url']) or not robot.can_fetch(agent,item['url']): raise ValueError('URL outside origin or blocked by robots.txt')
                time.sleep(1)
                source_html = download(item['url'])
            report.append(compare(item,source_html))
        except (OSError,ValueError,RecursionError) as error:
            report.append({'id':item['id'],'url':item['url'],'status':'unverified','error':str(error)})
        node.clear()
        if len(report)>=args.limit: break
    print(json.dumps({'sample_count':len(report),'results':report},ensure_ascii=False,indent=2))


if __name__ == '__main__':
    main()
