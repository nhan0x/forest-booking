#!/usr/bin/env python3
"""Read a table from an .xlsx (first sheet, or --sheet) or .csv file and print JSON:
{"sheet": name, "headers": [...], "rows": [[...], ...]}. The header row is the first row with at least
two non-empty cells. Used for Seller Center exports (GMV per video)."""
import argparse
import csv
import json
import posixpath
import re
import sys
import zipfile
from xml.etree import ElementTree as ET

REL = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id'


def col_index(ref):
    letters = re.match('[A-Z]+', ref)[0]
    n = 0
    for ch in letters:
        n = n * 26 + ord(ch) - 64
    return n - 1


def read_xlsx(path, wanted):
    with zipfile.ZipFile(path) as book:
        shared = []
        if 'xl/sharedStrings.xml' in book.namelist():
            shared = [''.join(n.itertext()) for n in ET.fromstring(book.read('xl/sharedStrings.xml'))]
        rels = {n.get('Id'): n.get('Target') for n in ET.fromstring(book.read('xl/_rels/workbook.xml.rels'))}
        sheets = ET.fromstring(book.read('xl/workbook.xml')).findall('.//{*}sheet')
        sheet = next((s for s in sheets if wanted and s.get('name').strip().upper() == wanted.strip().upper()), sheets[0])
        dest = rels[sheet.get(REL)]
        xml = ET.fromstring(book.read(dest.lstrip('/') if dest.startswith('/') else posixpath.join('xl', dest)))
        rows = []
        for row in xml.findall('.//{*}sheetData/{*}row'):
            cells = {}
            for cell in row.findall('{*}c'):
                value = cell.findtext('{*}v', '')
                if cell.get('t') == 's' and value:
                    value = shared[int(value)]
                elif cell.get('t') == 'inlineStr':
                    value = ''.join(cell.find('{*}is').itertext())
                cells[col_index(cell.get('r'))] = value.strip()
            width = max(cells) + 1 if cells else 0
            rows.append([cells.get(i, '') for i in range(width)])
        return sheet.get('name'), rows


def read_csv(path):
    with open(path, newline='', encoding='utf-8-sig') as f:
        sample = f.read(4096)
        f.seek(0)
        dialect = csv.Sniffer().sniff(sample, delimiters=',;\t') if sample else csv.excel
        return 'CSV', [[c.strip() for c in r] for r in csv.reader(f, dialect)]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('file')
    parser.add_argument('--sheet', default='')
    parser.add_argument('--csv', action='store_true')
    args = parser.parse_args()
    name, rows = read_csv(args.file) if args.csv else read_xlsx(args.file, args.sheet)
    start = next((i for i, r in enumerate(rows) if sum(1 for c in r if c) >= 2), 0)
    headers = rows[start] if rows else []
    body = [r for r in rows[start + 1:] if any(r)]
    json.dump({'sheet': name, 'headers': headers, 'rows': body}, sys.stdout, ensure_ascii=False)


if __name__ == '__main__':
    main()
