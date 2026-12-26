import os
import pathlib
import subprocess
import tempfile
import xml.etree.ElementTree as ET

root = pathlib.Path(__file__).resolve().parent
php = os.environ.get('CODECART_PHP', 'php')
ns = {'g': 'http://base.google.com/ns/1.0'}
with tempfile.TemporaryDirectory() as d:
    path = pathlib.Path(d)
    (path / 'image').mkdir()
    (path / 'image' / 'pump.jpg').write_bytes(b'fixture')
    def fetch(store):
        return subprocess.check_output([php, str(root / 'merchant_feed_fixture.php'), d, str(store)], text=True)
    first = fetch(0)
    items = ET.fromstring(first).findall('./channel/item')
    assert len(items) == 2
    assert items[0].find('g:gtin', ns) is None and items[0].find('g:identifier_exists', ns) is None
    assert items[1].findtext('g:gtin', namespaces=ns) == '4006381333931'
    assert items[0].findtext('g:price', namespaces=ns) == '125.00 DKK'
    assert items[0].findtext('g:sale_price', namespaces=ns) == '100.00 DKK'
    assert items[0].findtext('g:availability', namespaces=ns) == 'in_stock'
    assert items[0].findtext('g:condition', namespaces=ns) == 'used'
    assert items[1].findtext('g:condition', namespaces=ns) == 'refurbished'
    assert ET.fromstring(first).findtext('./channel/language') == 'en-gb'
    assert items[1].findtext('g:availability', namespaces=ns) == 'out_of_stock'
    assert [i.findtext('g:item_group_id', namespaces=ns) for i in items] == ['cc-0-7'] * 2
    assert [i.findtext('g:variant_option/g:value', namespaces=ns) for i in items] == ['Small', 'Large']
    assert fetch(0) == first
    assert (path / 'generation.log').read_text().splitlines() == ['generate']
    second = fetch(1)
    assert ET.fromstring(second).findtext('./channel/title') == 'Shop 1'
    assert 'cc-1-7' in second and 'cc-0-7' not in second
    assert (path / 'generation.log').read_text().splitlines() == ['generate','generate']
    bad = ET.fromstring(fetch(2)).findall('./channel/item')
    assert len(bad) == 2 and all(i.find('g:item_group_id', ns) is None for i in bad)
    fractional = ET.fromstring(fetch(4)).findall('./channel/item')
    assert fractional[0].findtext('g:availability', namespaces=ns) == 'out_of_stock'
    special = ET.fromstring(fetch(3)).findall('./channel/item')
    assert special[1].findtext('g:variant_option/g:value', namespaces=ns) == 'Large]]>Blue'
    inventory = ET.fromstring(subprocess.check_output([php,str(root / 'merchant_feed_fixture.php'),d,'0','inventory'],text=True))
    assert inventory.findtext('./channel/inventory') == '1'
    inv_items = inventory.findall('./channel/item')
    assert len(inv_items) == len(items)
    for full, inv in zip(items, inv_items):
        assert inv.findtext('g:id',namespaces=ns) == full.findtext('g:id',namespaces=ns)
        for field in ('price','sale_price','availability'):
            assert inv.findtext('g:'+field,namespaces=ns) == full.findtext('g:'+field,namespaces=ns)
        assert inv.find('g:image_link',ns) is None and inv.find('description') is None
    assert fetch(0) == first
print('PASS real feed action: identifiers, prices, variants, cache, store separation')
