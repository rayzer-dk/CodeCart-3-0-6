import sys
from pathlib import Path
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from merchant_consistency import compare

url = 'https://store.test/pump'
feed = {'url':url,'price':'100.00 DKK','sale_price':'80.00 DKK','availability':'in_stock','gtin':'4006381333931','id':'1'}
html = '''<html><head><link rel="canonical" href="https://store.test/pump"><script type="application/ld+json">{"@graph":[{"@type":"Product","url":"https://store.test/pump","gtin13":"4006381333931","offers":{"@type":"Offer","price":"80.00","priceCurrency":"DKK","availability":"https://schema.org/InStock"}},{"@type":"Product","url":"https://store.test/other","offers":{"price":"999","priceCurrency":"DKK"}}]}</script></head><body><h2 class="price ccp-product-price">80,00 kr</h2></body></html>'''
assert compare(feed,html)['status']=='match'
assert 'price' in compare(feed,html.replace('"80.00"','"81.00"'))['mismatches']
assert 'availability' in compare(feed,html.replace('InStock','OutOfStock'))['mismatches']
assert 'currency' in compare(feed,html.replace('"DKK"','"EUR"'))['mismatches']
assert 'visible_price' in compare(feed,html.replace('80,00 kr','81,00 kr'))['mismatches']
assert compare(feed,html.replace('ccp-product-price','unknown'))['status']=='unverified'
assert compare(feed,'<html><body>No structured data</body></html>')['status']=='unverified'
assert 'canonical' in compare(feed,html.replace('href="https://store.test/pump"','href="https://store.test/wrong"'))['mismatches']
print('PASS Merchant consistency: exact variant, price, currency, availability, visible price and unknown states')
