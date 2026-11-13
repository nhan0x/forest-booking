"""Read the mapped Google Sheets tab from its XLSX export, preserving merged ID ranges."""
import argparse
import datetime
import json
import posixpath
import re
import zipfile
from collections import Counter
from pathlib import Path
from xml.etree import ElementTree as ET

TAB = 'KOC CỦA THẢO T7'
GID = '1859847379'
HEADERS = {'id':'id','tên':'name','cast':'fee','ngày air':'date','link air':'url',
           'link tiktok':'profile','sản phẩm':'product','cập nhật':'status','tình hình thanh toán':'payment'}

def read_rows(path):
    with zipfile.ZipFile(path) as book:
        sheets = ET.fromstring(book.read('xl/workbook.xml')).findall('.//{*}sheet')
        target = next(sheet for sheet in sheets if sheet.get('name','').strip() == TAB)
        rel_id = target.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id')
        links = ET.fromstring(book.read('xl/_rels/workbook.xml.rels'))
        dest = next(item.get('Target') for item in links if item.get('Id') == rel_id)
        xml = ET.fromstring(book.read(dest.lstrip('/') if dest.startswith('/') else posixpath.join('xl',dest)))
        shared = [''.join(node.itertext()) for node in ET.fromstring(book.read('xl/sharedStrings.xml'))]
    rows = {}
    for row in xml.findall('.//{*}sheetData/{*}row'):
        cells = {}
        for cell in row.findall('{*}c'):
            raw = cell.findtext('{*}v','')
            if cell.get('t') == 's' and raw:
                raw = shared[int(raw)]
            elif cell.get('t') == 'inlineStr':
                raw = ''.join(cell.itertext())
            if raw.strip():
                cells[re.match('[A-Z]+',cell.get('r')).group()] = raw.strip()
        rows[int(row.get('r'))] = cells
    columns = {HEADERS[v.lower()]:k for k,v in rows[1].items() if v.lower() in HEADERS}
    if not {'id','url','fee','date','name','payment'} <= columns.keys():
        raise ValueError('Tiêu đề đã thay đổi. Cần đối chiếu lại các cột.')
    anchors = {}
    for merge in xml.findall('.//{*}mergeCell'):
        match = re.fullmatch(r'([A-Z]+)(\d+):\1(\d+)',merge.get('ref'))
        if match and match[1] == columns['id']:
            for n in range(int(match[2]),int(match[3])+1):
                anchors[n] = int(match[2])
    return rows, columns, anchors

def review(path):
    rows, columns, anchors = read_rows(path)
    records, seen, groups, creators = [], {}, set(), set()
    for n,cells in rows.items():
        if n == 1: continue
        values = {field:cells.get(col,'') for field,col in columns.items()}
        if not any(values.values()): continue
        anchor = anchors.get(n,n)
        handle = rows.get(anchor,{}).get(columns['id'],'').strip().lstrip('@').lower()
        issues = []
        if not re.fullmatch(r'[a-z0-9._]+',handle):
            issues.append('Xác minh ID KOC và đợt'); handle = ''
        else:
            groups.add(anchor); creators.add(handle)
        fee = rows.get(anchor,{}).get(columns['fee'],'')
        amount, mode = None,None
        if re.fullmatch(r'0(?:\.0+)?|free\s*cast',fee,re.I): amount,mode=0,'free'
        else:
            match=re.fullmatch(r'(\d+)\s*k\s*/\s*(?:vid|video|clip)',fee,re.I)
            if match: amount,mode=int(match[1])*1000,'clip'
            elif fee: issues.append('Xác minh đơn vị hoặc cách tính phí')
        url=values['url']
        video=re.fullmatch(r'https?://(?:www\.)?tiktok\.com/@[^/?#]+/video/(\d+)(?:[/?#].*)?',url,re.I)
        key=video[1] if video else ''
        if url and not key: issues.append('Xác minh link đầy đủ hoặc ID video')
        if key:
            if key in seen: issues.append(f'ID video trùng dòng {seen[key]}')
            else: seen[key]=n
            author=re.search(r'/@([^/]+)',url)[1].lower()
            if handle and author!=handle: issues.append('ID kênh trong link khác KOC')
        date=None
        raw=values['date']
        if url and re.fullmatch(r'\d+(?:\.0+)?',raw) and 40000<=float(raw)<=65000:
            date=str(datetime.date(1899,12,30)+datetime.timedelta(days=int(float(raw))))
        elif url: issues.append('Thiếu ngày đăng đầy đủ')
        if values['payment']: issues.append('Đối chiếu chứng từ trước khi ghi tiền thực trả')
        records.append(dict(row=n,booking_anchor=anchor if handle else None,koc=handle,video_url=url,
                            video_id=key,published_at=date,source_date=raw,source_fee=fee,fee_vnd=amount,
                            fee_mode=mode,source_status=values.get('status'),source_payment=values['payment'],
                            issues=issues))
    return dict(sheet=TAB,gid=GID,summary=dict(rows=len(records),unique_koc=len(creators),
        candidate_bookings=len(groups),rows_with_video_link=sum(bool(r['video_url']) for r in records),
        unique_full_video_ids=len(seen),rows_flagged=sum(bool(r['issues']) for r in records)),rows=records)

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('file',type=Path)
    args=parser.parse_args()
    print(json.dumps(review(args.file),ensure_ascii=False))
