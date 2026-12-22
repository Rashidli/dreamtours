#!/usr/bin/env python3
"""Builds the admin dark theme from the light stylesheets.

    python3 -I tools/admin-dark/build.py

Outputs (public/assets/css):
  admin-dark-bootstrap.css  the template's dark Bootstrap, recoloured to the DreamTour neutral dark palette
  admin-dark-app.css        the template's dark app.css, recoloured the same way
  admin-dark.css            every colour of the admin's own stylesheets mapped to dark, scoped to html.admin-dark,
                            followed by tools/admin-dark/base.css (hand-written: page frame, Bootstrap gaps, select2)

Run it again after changing any admin-*.css file. The mapping keeps brand and status colours, turns light
surfaces dark, dark text light, light borders dark, and pastel tints into dark tints of the same hue.
"""
import colorsys
import os
import re
import sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
CSS = os.path.join(ROOT, 'public', 'assets', 'css')

# DreamTour dark palette (same family as the dashboard's dark mode)
PAGE, SURF, SURF2, INPUT = (15, 17, 21), (23, 26, 33), (30, 34, 43), (18, 21, 27)
BORDER, BORDER2 = (42, 47, 58), (52, 58, 70)
TEXT, TEXT2, MUTED, FAINT = (229, 231, 235), (203, 213, 225), (163, 172, 186), (130, 139, 153)

# Own stylesheets, in the order the pages load them (admin-ui last). The dashboard studio has its own dark mode.
SOURCES = ['brand.css', 'admin-crm.css', 'admin-alerts.css', 'admin-bookings.css', 'admin-catalogue.css', 'admin-cms.css',
           'admin-customerdetail.css', 'admin-customers.css', 'admin-dashboard.css', 'admin-finance.css', 'admin-leads.css',
           'admin-messages.css', 'admin-mytrips.css', 'admin-newbooking.css', 'admin-payments.css', 'admin-roster.css',
           'admin-team.css', 'admin-tour-form.css', 'admin-tripplan.css', 'admin-vehicles.css', 'admin-waitlist.css', 'admin-ui.css']

# <style> blocks inside admin Blade views (pages that carry their own CSS). PDFs, receipts and the login layout are left out.
BLADE_STYLES = ['alerts/_dropdown.blade.php', 'segments/form.blade.php', 'landing/form.blade.php', 'settings/index.blade.php', 'includes/footer.blade.php']

# Already dark or handled by hand.
SKIP_SELECTOR = re.compile(r'\.vertical-menu|#sidebar-menu|\.navbar-brand-box|#page-topbar|\.ds-|\.menu-search|\.admin-logo|data-sidebar|\.vertical-collpsed|\.ds-role-dock')

# The template's navy dark → neutral dark.
TEMPLATE_MAP = {
    '#1d222e': '#0f1115', '#1b1f2b': '#0d0f13', '#252b3b': '#171a21', '#242a3a': '#161920', '#292f3f': '#12151b',
    '#293041': '#1b1f27', '#2d3448': '#2a2f3a', '#353d55': '#323845', '#42485a': '#3b414d', '#575d68': '#555c69',
    '#79859c': '#c9d1dc', '#8590a5': '#b4bdca', '#919bae': '#a3acba', '#747c8b': '#8e97a5',
}

NAMED = {'white': (255, 255, 255), 'black': (0, 0, 0), 'silver': (192, 192, 192), 'gray': (128, 128, 128), 'grey': (128, 128, 128),
         'whitesmoke': (245, 245, 245), 'gainsboro': (220, 220, 220), 'lightgray': (211, 211, 211), 'lightgrey': (211, 211, 211)}
COLOUR = re.compile(r'#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{4}\b|#[0-9a-fA-F]{3}\b|rgba?\([^)]*\)|\b(?:' + '|'.join(NAMED) + r')\b', re.I)


def parse(tok):
    t = tok.lower()
    if t in NAMED:
        return NAMED[t] + (1.0,)
    if t.startswith('#'):
        h = t[1:]
        if len(h) in (3, 4):
            h = ''.join(c * 2 for c in h)
        a = int(h[6:8], 16) / 255 if len(h) == 8 else 1.0
        return int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16), a
    nums = re.findall(r'[\d.]+%?', t)
    if len(nums) < 3:
        return None
    def ch(v):
        return round(float(v[:-1]) * 2.55) if v.endswith('%') else round(float(v))
    a = 1.0
    if len(nums) >= 4:
        a = float(nums[3][:-1]) / 100 if nums[3].endswith('%') else float(nums[3])
    return ch(nums[0]), ch(nums[1]), ch(nums[2]), a


def fmt(rgb, a=1.0):
    r, g, b = (max(0, min(255, int(round(x)))) for x in rgb)
    if a >= 0.999:
        return '#%02x%02x%02x' % (r, g, b)
    return 'rgba(%d, %d, %d, %s)' % (r, g, b, ('%.3f' % a).rstrip('0').rstrip('.'))


def hls(rgb):
    return colorsys.rgb_to_hls(*(x / 255 for x in rgb))


def from_hls(h, l, s):
    return tuple(x * 255 for x in colorsys.hls_to_rgb(h, l, s))


def mix(a, b, t):
    return tuple(a[i] * t + b[i] * (1 - t) for i in range(3))


def tint(rgb, base, amount):
    h, l, s = hls(rgb)
    return mix(from_hls(h, 0.5, min(max(s, 0.35), 0.75)), base, amount)


def map_bg(c):
    r, g, b, a = c
    if a == 0:
        return None
    h, l, s = hls((r, g, b))
    if l >= 0.97 and s < 0.5 or l >= 0.985:
        out = SURF
    elif l >= 0.9 and s < 0.25:
        out = SURF2
    elif l >= 0.8 and s < 0.2:
        out = BORDER
    elif l >= 0.82:
        out = tint((r, g, b), SURF, 0.16)
    elif l >= 0.7 and s < 0.15:
        out = BORDER2
    else:
        return None  # brand, status and dark colours stay
    return fmt(out, a)


def map_text(c):
    r, g, b, a = c
    h, l, s = hls((r, g, b))
    if l >= 0.75:
        return None
    if s < 0.2:
        out = TEXT if l < 0.25 else TEXT2 if l < 0.4 else MUTED if l < 0.6 else FAINT
    else:
        out = from_hls(h, max(l, 0.68), min(s, 0.85))
    return fmt(out, a)


def map_border(c):
    r, g, b, a = c
    h, l, s = hls((r, g, b))
    if l >= 0.8 and s < 0.2:
        out = BORDER
    elif l >= 0.8:
        out = tint((r, g, b), BORDER, 0.28)
    elif l >= 0.4 and s < 0.15:
        out = BORDER2  # mid-grey outlines (search fields, inputs) would glow on dark
    else:
        return None
    return fmt(out, a)


def map_shadow(c):
    r, g, b, a = c
    if hls((r, g, b))[1] >= 0.6:
        return fmt((0, 0, 0), min(0.45, a + 0.2))
    return None


def map_auto(c):
    h, l, s = hls(c[:3])
    if l >= 0.6:
        return map_bg(c)
    if s >= 0.2:
        return None  # a brand or status colour (a bar, a dot, an accent) stays
    return map_text(c)


def kind_of(prop, value):
    p = prop.lower()
    if p.startswith('--'):
        words = set(re.split(r'[-_]+', p.strip('-')))
        if words & {'shadow', 'bevel', 'elevation', 'glow'}:
            return 'shadow'
        if words & {'page', 'body'} and words & {'bg', 'background'} or p in ('--ui-page', '--page-bg'):
            return 'page'
        if words & {'input'}:
            return 'border'
        if words & {'bg', 'surface', 'card', 'canvas', 'soft', 'track', 'background', 'panel', 'hover', 'stripe', 'tint', 'fill', 'base', 'paper', 'light', 'wash'}:
            return 'bg'
        if words & {'border', 'line', 'grid', 'ring', 'divider', 'outline', 'rule', 'stroke'}:
            return 'border'
        if words & {'text', 'ink', 'muted', 'fg', 'faint', 'heading', 'label', 'subtle', 'body', 'title'}:
            return 'text'
        return 'auto'
    if p in ('color', 'caret-color', 'text-decoration-color', '-webkit-text-fill-color', 'column-rule-color'):
        return 'text'
    if p in ('background', 'background-color', 'background-image'):
        return 'bg'
    if p.startswith('border') or p.startswith('outline'):
        return 'border'
    if p in ('box-shadow', 'text-shadow', 'filter'):
        return 'shadow'
    if p in ('fill', 'stroke', 'stop-color'):
        return 'auto'
    return None


def map_page(c):
    return fmt(PAGE, c[3]) if hls(c[:3])[1] >= 0.85 else None


MAPPERS = {'page': map_page, 'bg': map_bg, 'text': map_text, 'border': map_border, 'shadow': map_shadow, 'auto': map_auto}


def convert_value(kind, value):
    changed = False

    def rep(m):
        nonlocal changed
        c = parse(m.group(0))
        if not c:
            return m.group(0)
        out = MAPPERS[kind](c)
        if out is None:
            return m.group(0)
        changed = True
        return out
    new = COLOUR.sub(rep, value)
    return new if changed else None


def split_decls(body):
    out, depth, cur = [], 0, ''
    for ch in body:
        if ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        if ch == ';' and depth == 0:
            out.append(cur)
            cur = ''
        else:
            cur += ch
    if cur.strip():
        out.append(cur)
    return out


def scope(selectors):
    out = []
    for sel in selectors.split(','):
        sel = sel.strip()
        if not sel:
            continue
        if sel.startswith(':root') or sel == 'html':
            out.append('html.admin-dark' + sel[len(':root'):] if sel.startswith(':root') else 'html.admin-dark')
        elif sel.startswith('html'):
            out.append('html.admin-dark' + sel[4:])
        else:
            out.append('html.admin-dark ' + sel)
    return ', '.join(out)


def convert_rule(selectors, body):
    if SKIP_SELECTOR.search(selectors):
        return ''
    decls = []
    parsed = []
    for d in split_decls(body):
        if ':' not in d:
            continue
        prop, value = d.split(':', 1)
        parsed.append((prop.strip(), value.strip()))
    # Text on a kept (saturated, mid-tone) background stays as designed: dark text on an amber button, etc.
    kept_bg = False
    for prop, value in parsed:
        if kind_of(prop, value) == 'bg' and not prop.startswith('--'):
            for m in COLOUR.finditer(value):
                c = parse(m.group(0))
                if c and c[3] > 0.5 and map_bg(c) is None and hls(c[:3])[1] > 0.3:
                    kept_bg = True
    for prop, value in parsed:
        kind = kind_of(prop, value)
        if not kind or (kind == 'text' and kept_bg and not prop.startswith('--')):
            continue
        new = convert_value(kind, value)
        if new is not None:
            decls.append('%s: %s' % (prop, new))
    on_primary = any(kind_of(p, v) == 'bg' and re.search(r'var\(--(ui|bs)-primary\)', v) for p, v in parsed if not p.startswith('--'))
    if on_primary:
        for prop, value in parsed:
            c = parse(value.split('!')[0].strip()) if prop.lower() == 'color' else None
            if c and hls(c[:3])[1] >= 0.9:
                decls = [d for d in decls if not d.startswith('color:')]
                decls.append('color: #111318' + (' !important' if '!important' in value else ''))
    if not decls:
        return ''
    return '%s { %s; }\n' % (scope(selectors), '; '.join(decls))


def strip_comments(css):
    return re.sub(r'/\*.*?\*/', '', css, flags=re.S)


def walk(css):
    """Yields converted CSS for a block of rules (handles nested @media / @supports)."""
    out, i, n = [], 0, len(css)
    while i < n:
        j = css.find('{', i)
        if j < 0:
            break
        head = css[i:j].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            if css[k] == '{':
                depth += 1
            elif css[k] == '}':
                depth -= 1
            k += 1
        body = css[j + 1:k - 1]
        if head.startswith('@media') or head.startswith('@supports'):
            if 'print' in head:
                pass
            else:
                inner = walk(body)
                if inner.strip():
                    out.append('%s {\n%s}\n' % (head, inner))
        elif head.startswith('@'):
            pass  # @keyframes, @font-face, @import…
        elif head:
            out.append(convert_rule(head, body))
        i = k
    return ''.join(out)


def recolour_template(src, dst):
    css = open(os.path.join(CSS, src), encoding='utf-8').read()
    for a, b in TEMPLATE_MAP.items():
        css = re.sub(re.escape(a) + r'\b', b, css, flags=re.I)
    open(os.path.join(CSS, dst), 'w', encoding='utf-8').write('/* Generated by tools/admin-dark/build.py from %s — do not edit. */\n%s' % (src, css))


def main():
    recolour_template('bootstrap-dark.min.css', 'admin-dark-bootstrap.css')
    recolour_template('app-dark.min.css', 'admin-dark-app.css')
    parts = ['/* Generated by tools/admin-dark/build.py — do not edit. Admin dark theme: html.admin-dark. */\n',
             'html.admin-dark { color-scheme: dark; }\n']
    for name in SOURCES:
        path = os.path.join(CSS, name)
        if not os.path.exists(path):
            continue
        body = walk(strip_comments(open(path, encoding='utf-8').read()))
        if body.strip():
            parts.append('\n/* ── %s ── */\n%s' % (name, body))
    views = os.path.join(ROOT, 'resources', 'views', 'admin')
    for name in BLADE_STYLES:
        path = os.path.join(views, name)
        if not os.path.exists(path):
            continue
        blocks = re.findall(r'<style[^>]*>(.*?)</style>', open(path, encoding='utf-8').read(), flags=re.S)
        body = ''.join(walk(strip_comments(b)) for b in blocks)
        if body.strip():
            parts.append('\n/* ── views/admin/%s ── */\n%s' % (name, body))
    base = os.path.join(os.path.dirname(__file__), 'base.css')
    parts.append('\n/* ── base.css (hand-written) ── */\n' + open(base, encoding='utf-8').read())
    open(os.path.join(CSS, 'admin-dark.css'), 'w', encoding='utf-8').write(''.join(parts))
    print('admin-dark.css: %d bytes' % os.path.getsize(os.path.join(CSS, 'admin-dark.css')))


if __name__ == '__main__':
    sys.exit(main())
