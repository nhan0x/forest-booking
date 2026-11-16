#!/usr/bin/env python3
"""Read the monthly KOC tabs of the BOOKING FOREST HAIR workbook (.xlsx export) into the snapshot
format used by `php artisan booking:import-snapshot`. Merged ID ranges are inherited row by row,
so every source row keeps its raw cells and the values it got from the merge above it.

Usage: read_booking_workbook.py <file.xlsx> [--owners "THẢO=Thảo,MINH NGÂN=Ngân,NGÂN=Ngân"]
"""
import argparse
import datetime
import hashlib
import json
import posixpath
import re
import sys
import zipfile
from xml.etree import ElementTree as ET

SPREADSHEET_ID = '1qXJCaE9AjTpD5p4_9QOTSwAs-kbBtgeluMOdSbKsYEg'
REL = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id'


def read_sheets(path, owners):
    with zipfile.ZipFile(path) as book:
        shared = []
        if 'xl/sharedStrings.xml' in book.namelist():
            shared = [''.join(n.itertext()) for n in ET.fromstring(book.read('xl/sharedStrings.xml'))]
        rels = {n.get('Id'): n.get('Target') for n in ET.fromstring(book.read('xl/_rels/workbook.xml.rels'))}
        for sheet in ET.fromstring(book.read('xl/workbook.xml')).findall('.//{*}sheet'):
            name = sheet.get('name')
            owner = next((o for marker, o in owners if marker in name.upper()), None)
            month = re.search(r'T(\d{1,2})\b', name)
            if owner is None or not month:
                continue
            dest = rels[sheet.get(REL)]
            xml = ET.fromstring(book.read(dest.lstrip('/') if dest.startswith('/') else posixpath.join('xl', dest)))
            rows = {}
            for row in xml.findall('.//{*}sheetData/{*}row'):
                cells = {}
                for cell in row.findall('{*}c'):
                    value = cell.findtext('{*}v', '')
                    if cell.get('t') == 's' and value:
                        value = shared[int(value)]
                    elif cell.get('t') == 'inlineStr':
                        value = ''.join(cell.find('{*}is').itertext())
                    if value.strip():
                        cells[re.match('[A-Z]+', cell.get('r'))[0]] = value
                if cells:
                    rows[int(row.get('r'))] = cells
            merges = [n.get('ref') for n in xml.findall('.//{*}mergeCell')]
            yield name, owner, int(month[1]), rows, merges


def parse_date(text):
    if re.fullmatch(r'\d+(?:\.\d+)?', text) and 40000 <= float(text) <= 65000:
        return str(datetime.date(1899, 12, 30) + datetime.timedelta(days=int(float(text))))
    if re.fullmatch(r'\d{1,2}/\d{1,2}/\d{4}', text):
        try:
            return str(datetime.datetime.strptime(text, '%d/%m/%Y').date())
        except ValueError:
            return None
    return None


def parse_fee(text):
    if re.fullmatch(r'0(?:\.0+)?|free(?:cast)?(?:\s+.*)?', text, re.I):
        return 0, 'batch'
    m = re.fullmatch(r'(\d+(?:[.,]\d+)?)\s*(k|m|tr)(?:\s*/\s*(?:1\s*)?(vid|video|clip))?', text, re.I)
    if not m:
        return None, 'unknown'
    amount = round(float(m[1].replace(',', '.')) * {'k': 1000, 'm': 1000000, 'tr': 1000000}[m[2].lower()])
    return amount, 'clip' if m[3] else 'unknown'


def canon(header):
    """One name per meaning, whatever each staff member called the column."""
    h = re.sub(r'\s+', ' ', header.strip().lower())
    if h in ('id', 'id kênh'):
        return 'id'
    if h.startswith('cast'):
        return 'cast'
    if h.startswith('sản ph'):
        return 'sản phẩm'
    if h in ('cập nhật', 'tình trạng'):
        return 'cập nhật'
    if 'phụ trách' in h:
        return 'phụ trách'
    if h.startswith('tình hình thanh'):
        return 'tình hình thanh toán'
    if h in ('dịa chỉ',):
        return 'địa chỉ'
    return h


def build_rows(name, owner, month, rows, merges, year=None):
    head = rows.get(1, {})
    cols = {}
    for k, v in sorted(head.items(), key=lambda kv: (len(kv[0]), kv[0])):
        cols.setdefault(canon(v), k)
    cols.setdefault('tên', 'A')
    cols.setdefault('id', 'B')  # BOOKING KOC T12 has no header over the ID column.
    cols.setdefault('link air', 'L')  # Some Ngân tabs leave L1 empty while links sit in column L.
    merged = {}
    for ref in merges:
        x = re.fullmatch(r'([A-Z]+)(\d+):\1(\d+)', ref)
        if x:
            for n in range(int(x[2]), int(x[3]) + 1):
                merged[(x[1], n)] = int(x[2])
    for n, raw in rows.items():
        if n == 1:
            continue
        resolved = {k: rows.get(merged.get((k, n), n), {}).get(k, '') for k in set(head) | set(raw) | {'A', 'L'}}

        def get(key):
            return resolved.get(cols.get(key, ''), '').strip()

        issues = []
        row_owner = re.sub(r'\s+', ' ', get('phụ trách')) if 'phụ trách' in cols else ''
        if row_owner and owner and row_owner != owner:
            issues.append(f'Tab của {owner} nhưng cột phụ trách ghi "{row_owner}"')
        row_owner = row_owner or owner
        if not row_owner:
            issues.append('Chưa ghi người phụ trách')
        handle = get('id').lstrip('@').lower()
        if not re.fullmatch(r'[a-z0-9._]+', handle):
            handle = ''
            issues.append('Thiếu hoặc sai ID KOC')
        profile = re.search(r'tiktok\.com/@([^/?\s]+)', get('link tiktok'))
        if profile and handle and profile[1].lower() != handle:
            issues.append('ID khác đường dẫn kênh')
        published = parse_date(get('ngày air') or get('ngày đăng tải'))
        url = raw.get(cols['link air'], '').strip()
        if url and not published:
            issues.append('Thiếu ngày đăng đầy đủ')
        # A clip posted in a later month than the booking's tab (booked in August, aired in September) is normal:
        # both the tab month and the real post date are kept, with no warning.
        fee_text = get('cast')
        fee, fee_type = parse_fee(fee_text)
        if fee is None:
            issues.append('Phí chưa đủ rõ để tính')
        elif fee > 0 and fee_type == 'unknown':
            issues.append('Chưa rõ phí cả đợt hay mỗi clip')
        if url and not re.fullmatch(r'https?://(?:[a-z0-9-]+\.)?tiktok\.com/\S+', url, re.I):
            issues.append('Link cần đối chiếu')
        yield dict(
            sheet=name, row=n, anchor=merged.get((cols.get('id', 'B'), n), n), owner=row_owner, month=month, year=year,
            handle=handle, name=get('tên') or handle, contact=get('địa chỉ') or get('thông tin nhận hàng'),
            fee=fee, fee_type=fee_type, source_fee=fee_text, source_payment=get('tình hình thanh toán'),
            status=get('cập nhật'), product=get('sản phẩm') or 'Chưa rõ', url=url, published_at=published,
            ads_code=raw.get(cols.get('code ads', ''), '').strip(), raw=raw, resolved=resolved, headers=head, issues=issues,
        )


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('file')
    parser.add_argument('--owners', default='MINH NGÂN=Ngân,THẢO=Thảo,NGÂN=Ngân',
                        help='Tab-name marker = owner name, checked in order (put longer markers first). '
                             'An empty owner (BOOKING KOC=) means: read the "Ng phụ trách" column of each row.')
    parser.add_argument('--year-of', default='', help='Tab-name marker = year for tabs from another year, e.g. "BOOKING KOC T12=2025"')
    args = parser.parse_args()
    owners = [tuple(part.split('=', 1)) for part in args.owners.split(',')]
    owners = [(marker.strip().upper(), owner.strip()) for marker, owner in owners]
    years = [tuple(part.split('=', 1)) for part in args.year_of.split(',') if '=' in part]
    out = []
    for name, owner, month, rows, merges in read_sheets(args.file, owners):
        year = next((int(y) for marker, y in years if marker.strip().upper() in name.upper()), None)
        out.extend(build_rows(name, owner, month, rows, merges, year))
    with open(args.file, 'rb') as f:
        digest = hashlib.sha256(f.read()).hexdigest()
    json.dump(dict(spreadsheet_id=SPREADSHEET_ID, sha256=digest, rows=out), sys.stdout, ensure_ascii=False)


if __name__ == '__main__':
    main()
