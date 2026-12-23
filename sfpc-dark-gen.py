#!/usr/bin/env python3
"""sfpc-dark-gen.py — sfpc_dark.css 를 만든다 (개발용 도구, 서버에서는 돌리지 않는다)

밝은 화면용 스타일(style.css · sfpc_purple.css · sfpc.css · cm/cm.css 와 화면 파일 안의 <style>)을 읽어,
색이 들어간 선언마다 어두운 화면용 짝을 만들어 `html.sfpc-dark` 아래에 적는다.
원본 스타일은 고치지 않는다 — sfpc_dark.css 한 장을 얹고 <html> 에 sfpc-dark 를 붙이면 어두워지고, 빼면 예전 그대로다.

    python3 sfpc-dark-gen.py        # sfpc_dark.css 를 다시 쓴다

색 바꾸는 규칙 (HSL 에서 밝기만 뒤집고 색조는 지킨다. 무채색은 첫 화면의 보라 쪽으로 물들인다)
  · 바탕: 밝은 색 → 짙은 보라 (흰 카드가 바닥보다 조금 밝게). 파스텔 딱지는 같은 색조의 어두운 색. 짙은 강조색(버튼)은 그대로.
  · 글자: 어두운 색 → 밝은 색. 원래 밝은 글자(어두운 바탕 위)는 그대로.
  · 선: 밝은 선 → 어두운 바탕에서 보이는 보라 선.
이미 어두운 화면(첫 화면 .lp · SFPC 안내 .abx · .dark)의 규칙은 건드리지 않는다.
맨 아래 MANUAL 은 자동으로 안 되는 곳을 손으로 맞춘 것이다.
"""
import re, colorsys, pathlib

HERE = pathlib.Path(__file__).parent
CSS = ['style.css', 'sfpc_purple.css', 'sfpc.css', 'cm/cm.css']
PHP_STYLE = []   # 접수 안내(.apx) · 지역별 현황은 처음부터 어두운 화면이라 건드리지 않는다
SKIP_SEL = re.compile(r'\.apx|\.hostmark|\.lp\b|\.lp-|\.abx|\.dark\b|\.topbar\.admin|\.demobar|\.sfpc-zap|\.sfpc-boss|\.wm-|\.sfpc-world|\.char-|\.rg-|\.sfpc-mini\b')
NAMED = {'white': '#ffffff', 'black': '#000000'}
COLOR = re.compile(r'#[0-9a-fA-F]{3,8}\b|rgba?\([^)]*\)|var\(--[\w-]+\)|\b(?:white|black)\b')
BG = ('background', 'background-color', 'background-image')
TEXT = ('color', '-webkit-text-fill-color', 'caret-color', 'fill', 'stroke')
BORDER_RE = re.compile(r'^(border|outline|column-rule|text-decoration)')


def strip_comments(s):
    return re.sub(r'/\*.*?\*/', '', s, flags=re.S)


def parse(s):
    """[(at-rule 묶음 목록, 선택자, 선언 글)]"""
    out, i, n, stack = [], 0, len(s), []
    while i < n:
        j = s.find('{', i); k = s.find('}', i)
        if k != -1 and (j == -1 or k < j):
            if stack: stack.pop()
            i = k + 1; continue
        if j == -1: break
        head = s[i:j].strip()
        if head.startswith('@'):
            if re.match(r'@(media|supports|layer|container)', head):
                stack.append(head); i = j + 1; continue
            depth, m = 1, j + 1          # @keyframes · @font-face 등은 통째로 건너뛴다
            while m < n and depth:
                depth += s[m] == '{'; depth -= s[m] == '}'; m += 1
            i = m; continue
        m = s.find('}', j)
        out.append((list(stack), head, s[j + 1:m])); i = m + 1
    return out


def to_rgba(tok):
    t = NAMED.get(tok.lower(), tok)
    if t.startswith('#'):
        h = t[1:]
        if len(h) in (3, 4): h = ''.join(c * 2 for c in h)
        r, g, b = (int(h[x:x + 2], 16) / 255 for x in (0, 2, 4))
        return r, g, b, (int(h[6:8], 16) / 255 if len(h) == 8 else 1.0)
    m = re.match(r'rgba?\(([^)]*)\)', t)
    if m:
        p = [x for x in re.split(r'[,\s/]+', m.group(1).strip()) if x]
        if len(p) < 3 or any('var' in x or 'calc' in x for x in p): return None
        f = lambda x: float(x[:-1]) * 2.55 if x.endswith('%') else float(x)
        a = (float(p[3][:-1]) / 100 if p[3].endswith('%') else float(p[3])) if len(p) > 3 else 1.0
        return f(p[0]) / 255, f(p[1]) / 255, f(p[2]) / 255, a
    return None


def fmt(r, g, b, a):
    c = [max(0, min(255, round(x * 255))) for x in (r, g, b)]
    return '#%02X%02X%02X' % tuple(c) if a >= 0.999 else 'rgba(%d,%d,%d,%s)' % (*c, ('%.2f' % a).rstrip('0').rstrip('.'))


def shift(rgba, role):
    r, g, b, a = rgba
    h, l, s = colorsys.rgb_to_hls(r, g, b)
    if a < 0.05: return rgba
    if role == 'bg':
        if l < 0.62 and (s > 0.30 or l < 0.5): return rgba          # 짙은 바탕 · 강조색 버튼은 그대로
        if l >= 0.9:
            if s >= 0.25 and not (0.66 < h < 0.80): l, s = 0.17 + (1 - l) * 0.5, min(s, 0.50)     # 파스텔 딱지
            else: h, s, l = 0.728, 0.42, 0.080 + (l - 0.9) * 0.62    # 흰색 계열 → 보라빛 어둠 (흰 카드 0.142 · 바닥 0.13 안팎)
        else: l, s = 0.34 - (l - 0.5) * 0.35, min(s, 0.55)
    elif role == 'text':
        if l > 0.55: return rgba
        if s < 0.15: h, s = 0.71, 0.28
        l = 0.93 - l * 0.45
        s = min(s, 0.85)
    else:  # border
        if 0.35 <= l <= 0.65 and s > 0.30: return rgba
        if l >= 0.5:
            if s < 0.20 or (0.66 < h < 0.80): h, s = 0.728, 0.36
            l = 0.21 + (1 - l) * 0.5
        else: l = 0.80 - l * 0.6
    r, g, b = colorsys.hls_to_rgb(h, l, s)
    return r, g, b, a


def main():
    srcs = []
    for f in CSS: srcs.append((f, strip_comments((HERE / f).read_text(encoding='utf-8'))))
    for f in PHP_STYLE:
        for blk in re.findall(r'<style[^>]*>(.*?)</style>', (HERE / f).read_text(encoding='utf-8'), flags=re.S):
            srcs.append((f, strip_comments(blk)))
    rules = []
    for f, s in srcs:
        for r in parse(s): rules.append((f,) + r)

    var = {}
    for f, st, sel, body in rules:
        if sel.strip() in (':root', 'html'):
            for m in re.finditer(r'(--[\w-]+)\s*:\s*([^;]+)', body): var[m.group(1)] = m.group(2).strip()

    def resolve(tok, depth=0):
        m = re.match(r'var\((--[\w-]+)\)', tok)
        if not m: return to_rgba(tok)
        v = var.get(m.group(1))
        if v is None or depth > 5: return None
        return resolve(v, depth + 1) if v.startswith('var(') else to_rgba(v)

    out, count = [], 0
    for f, st, sel, body in rules:
        if '<?' in sel or '<?' in body: continue
        if sel.strip() in (':root', 'html') or SKIP_SEL.search(sel): continue
        decls = []
        for d in re.split(r';(?![^(]*\))', body):
            if ':' not in d: continue
            prop, val = d.split(':', 1); prop = prop.strip().lower(); val = val.strip()
            if prop.startswith('--'): continue
            role = 'bg' if prop in BG else 'text' if prop in TEXT else 'border' if BORDER_RE.match(prop) else None
            if role is None or 'url(' in val and not COLOR.search(re.sub(r'url\([^)]*\)', '', val)): continue
            changed = [False]
            def rep(m):
                c = resolve(m.group(0))
                if c is None: return m.group(0)
                changed[0] = changed[0] or m.group(0).startswith('var(') or shift(c, role) != c
                return fmt(*shift(c, role))
            parts = re.split(r'(url\([^)]*\))', val)
            new = ''.join(p if p.startswith('url(') else COLOR.sub(rep, p) for p in parts)
            if changed[0] or new != val or COLOR.search(val): decls.append('%s:%s' % (prop, new))   # 안 바뀐 색도 적는다 — 적지 않으면 더 약한 규칙의 바뀐 색이 이긴다
        if not decls: continue
        sels = []
        for one in re.split(r',(?![^(]*\))', sel):
            one = one.strip()
            if not one: continue
            if re.match(r'^(html|:root)\b', one): one = re.sub(r'^(html|:root)', '', one).strip()
            sels.append('html.sfpc-dark' + (' ' + one if one else ''))
        line = '%s{%s}' % (', '.join(sels), '; '.join(decls))
        for a in reversed(st): line = '%s{ %s }' % (a, line)
        out.append(line); count += 1

    # 화면 파일 안에 직접 적힌 var(--…) 를 위한 변수 짝
    roles = {'bg': ['--b25', '--b50', '--b100', '--fill'], 'border': ['--b200', '--b300', '--line', '--line-2'],
             'text': ['--b600', '--b700', '--b800', '--b900', '--ink', '--ink-2', '--ink-3', '--accent']}
    vs = []
    for role, names in roles.items():
        for nme in names:
            c = resolve('var(%s)' % nme)
            if c: vs.append('%s:%s' % (nme, fmt(*shift(c, role))))
    head = ('/* sfpc_dark.css — SFPC 사이트의 어두운 테마. 손으로 고치지 않는다: sfpc-dark-gen.py 가 만든다.\n'
            '   (손으로 맞출 것은 그 파일의 MANUAL 에 적는다.) <html class="sfpc-dark"> 일 때만 듣는다. */\n')
    body = 'html.sfpc-dark{%s; color-scheme:dark}\n' % '; '.join(vs) + '\n'.join(out) + '\n' + MANUAL
    (HERE / 'sfpc_dark.css').write_text(head + body, encoding='utf-8')
    print('rules', count, 'bytes', len(head + body))


MANUAL = r'''
/* ── MANUAL: 자동으로 안 되는 곳 ── */
html.sfpc-dark body{background-color:#140A24; color:#E8E5F8;
  background-image:linear-gradient(rgba(127,119,221,.07) 1px, transparent 1px), linear-gradient(90deg, rgba(93,202,165,.05) 1px, transparent 1px);
  background-size:48px 48px; background-attachment:fixed}
html.sfpc-dark ::selection{background:#5B4EC2; color:#fff}
html.sfpc-dark a{color:#B9B2F2}
html.sfpc-dark a:hover{color:#9FE1CB}
html.sfpc-dark input, html.sfpc-dark select, html.sfpc-dark textarea{background-color:#1D1238; color:#F1EFFC; border-color:#4A3F8A}
html.sfpc-dark input::placeholder, html.sfpc-dark textarea::placeholder{color:#8780A6}
html.sfpc-dark input:disabled, html.sfpc-dark select:disabled, html.sfpc-dark textarea:disabled, html.sfpc-dark input[readonly]{background-color:#150D29; color:#A9A3CC}
html.sfpc-dark input[type=checkbox], html.sfpc-dark input[type=radio]{accent-color:#7F77DD}
html.sfpc-dark dialog{background:#1D1238; color:#E8E5F8; border-color:#4A3F8A}
html.sfpc-dark dialog::backdrop{background:rgba(8,4,18,.72)}
html.sfpc-dark hr{border-color:#3A3170}
/* 문제 지문 — 그림은 흰 바탕 기준으로 그려져 있어 흰 판 위에 올린다. 지문에 직접 적힌 글자색은 화면 색을 따르게 한다 */
html.sfpc-dark .md img{background:#fff; border-radius:8px; padding:6px}
html.sfpc-dark .md [style*="color"]{color:inherit !important}
html.sfpc-dark .md [style*="background"]{background-color:transparent !important}
html.sfpc-dark .md table, html.sfpc-dark .md th, html.sfpc-dark .md td{border-color:#4A3F8A}
html.sfpc-dark .md th{background:#241848}
html.sfpc-dark .md pre, html.sfpc-dark .md code, html.sfpc-dark pre{background:#0F0820; color:#E8E5F8; border-color:#3A3170}
html.sfpc-dark table.list th, html.sfpc-dark th{color:#AFA9EC}
html.sfpc-dark .sblock .cap{color:#AFA9EC}
/* 기출문제 */
html.sfpc-dark .sfpc-kc .kc-years a.on{background:#5B4EC2; border-color:#7F77DD; color:#fff}
html.sfpc-dark .sfpc-kc .kc-stages a.on{color:#9FE1CB; border-bottom-color:#5DCAA5}
html.sfpc-dark .sfpc-kc .kc-list .kc-no{color:#9FE1CB}
'''

if __name__ == '__main__':
    main()
