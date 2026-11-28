"""Builds screens.html, the Flagman screens mockup, from switchyard-ui's real stylesheet and icons.

Run: python build.py (writes screens.html next to this file).
"""
import pathlib
import re

HERE = pathlib.Path(__file__).parent
UI = HERE / '../../../switchyard-ui/public'
CSS_HREF = '../../../switchyard-ui/public/switchyard.css'

icons = (UI / 'icons.svg').read_text(encoding='utf-8')
symbols = '\n'.join(re.findall(r'<symbol.*?</symbol>', icons, re.S))
# Proposed for switchyard-ui: a flag, a bell-off and a mail icon (not in icons.svg yet).
symbols += '''
<symbol id="flag" viewBox="0 0 16 16"><path d="M3 15V1.5M3 2.5h9l-2 3 2 3H3"/></symbol>
<symbol id="mute" viewBox="0 0 16 16"><path d="M2 6h3l4-3.5v11L5 10H2zM11.5 6l3 4M14.5 6l-3 4"/></symbol>
<symbol id="mail" viewBox="0 0 16 16"><rect x="1.5" y="3" width="13" height="10"/><path d="m1.5 3.5 6.5 5 6.5-5"/></symbol>
<symbol id="send" viewBox="0 0 16 16"><path d="M1.5 7.5 14.5 1.5 9 14.5 7.5 9z"/><path d="M7.5 9 14.5 1.5"/></symbol>
'''


def ic(name, sm=True):
    return f'<svg class="sy-icon{" sm" if sm else ""}" aria-hidden="true"><use href="#{name}"></use></svg>'


MARK_FM = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true">'
           '<rect x="4" y="2" width="2.5" height="20" style="fill:var(--sy-text)"></rect>'
           '<path d="M6.5 3h14l-3.5 5 3.5 5h-14z" style="fill:var(--sy-accent)"></path></svg>')
MARK_HW = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true">'
           '<rect x="3" y="3" width="18" height="18" style="fill:none;stroke:var(--sy-text);stroke-width:2"></rect>'
           '<path d="M12 7v5h5" style="fill:none;stroke:var(--sy-accent);stroke-width:2.4"></path></svg>')
MARK_FLUXX = '<img class="mk-mark" src="../../../fluxx/favicon.png" width="{s}" height="{s}" alt="" style="border-radius:4px">'
MARK_TB = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="3" height="16" style="fill:var(--sy-text)"></rect>'
           '<rect x="5" y="6" width="18" height="5" style="fill:var(--sy-accent)"></rect><path d="M8 6h3l-2.5 5h-3zM15 6h3l-2.5 5h-3z" style="fill:var(--sy-side)"></path></svg>')
MARK_SY = ('<svg class="mk-mark" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke-width="1.6" aria-hidden="true">'
           '<path d="M1 4h14M1 12h6c3 0 5-8 8-8" style="stroke:var(--sy-accent)"></path><path d="M1 12h14" style="stroke:var(--sy-edge)"></path></svg>')
MARKS = {'fluxx': MARK_FLUXX, 'tollbooth': MARK_TB, 'headway': MARK_HW, 'flagman': MARK_FM, 'kit': MARK_SY}


def prod(name):
    mark = MARKS[name]
    mark = mark.format(s=14) if '{s}' in mark else mark.replace('width="16" height="16"', 'width="14" height="14"')
    return f'<span class="fm-prod">{mark}{"suite" if name == "kit" else name}</span>'


def launcher_item(name, sub, current=False):
    return (f'<a href="#alerts" role="menuitem"{" aria-current=\"page\"" if current else ""}>{MARKS[name].format(s=24)}'
            f'<span style="display:flex;flex-direction:column;gap:2px"><b style="font-weight:600">{name}</b><small class="sy-mu">{sub}</small></span></a>')


def bar():
    return f'''<header class="sy-bar">
<a class="sy-bar-brand" href="#alerts">{MARK_SY}SWITCHYARD</a>
<details class="sy-launcher" data-menu><summary class="sy-launch">{ic('grid')}Products</summary><div class="sy-menu" role="menu" aria-label="Products"><div class="lbl">Installed products</div>
{launcher_item('fluxx', '1 run in progress · 1 failed')}
{launcher_item('tollbooth', 'error rate 7.9 % on catalog')}
{launcher_item('headway', 'next run 14:08 · 1 missed')}
{launcher_item('flagman', '2 critical alerts open', True)}</div></details>
<a class="sy-bar-search" href="#alerts">{ic('search')}Search the suite<kbd>Ctrl K</kbd></a>
<a class="sy-bar-alerts" href="#alerts"><span class="sy-dot bad"></span>2 critical</a>
<a class="sy-bar-health" href="#health"><span class="sy-dot warning"></span>4 warnings</a>
<details class="sy-user" data-menu><summary class="sy-bar-user"><span class="sy-avatar">OP</span>ops@demo.test</summary></details>
</header>'''


NAV = [
    ('alerts', 'flag', 'Alerts', '<span class="count bad">2</span>'),
    ('rules', 'sliders', 'Rules', '<span class="count">10</span>'),
    ('silences', 'mute', 'Silences', '<span class="count">1</span>'),
    ('channels', 'send', 'Channels', '<span class="count warning">1</span>'),
    ('health', 'pulse', 'Health', '<span class="count warning">1</span>'),
]


def side(current):
    items = ''.join(
        f'<a class="sy-nav{" on" if key == current else ""}" href="#{key}"{" aria-current=\"page\"" if key == current else ""}>{ic(icon, False)}{label}{count}</a>\n'
        for key, icon, label, count in NAV)
    return f'''<nav class="sy-side" aria-label="flagman">
<a class="sy-brand" href="#alerts">{MARK_FM.format(s=22)}<span>flagman</span></a>
{items}<div class="sy-side-foot">
<div class="state"><span class="sy-dot ok"></span>evaluation · tick 12 s ago</div>
<div>flagman 0.1 · symfony 8.2</div>
</div>
</nav>'''


def top(crumbs, search=None):
    parts = []
    for i, (label, href) in enumerate(crumbs):
        if i == len(crumbs) - 1:
            parts.append(f'<span class="here">{label}</span>')
        else:
            parts.append(f'<a href="{href}">{label}</a> <span class="slash">/</span> ')
    s = ''
    if search:
        s = f'<label class="sy-search">{ic("filter")}<span class="sy-sr">{search}</span><input placeholder="{search}" autocomplete="off"><span class="sy-kbd">/</span></label>'
    env = '<span class="sy-env"' + ('' if search else ' style="margin-left:auto"') + '><span class="sy-dot running"></span>prod</span>'
    return f'<div class="sy-top"><div class="sy-crumbs">{"".join(parts)}</div>{s}{env}</div>'


def frame(current, body):
    return f'''<div class="mk-frame">
{bar()}
<div class="sy-app">
{side(current)}
<main class="sy-main">
{body}
</main>
</div>
</div>'''


def section(anchor, title, path, intro):
    return f'<section class="mk-sec" id="{anchor}"><h2>{title} <span class="mk-pill">{path}</span></h2><p>{intro}</p></section>'


def ask(items):
    lis = ''.join(f'<li>{i}</li>' for i in items)
    return f'<div class="mk-sec" style="padding-top:0"><div class="mk-ask"><b>To decide:</b><ol>{lis}</ol></div></div>'


# ---------------------------------------------------------------- tones
SEV = {'critical': ('bad', 'CRITICAL'), 'warning': ('warning', 'WARNING'), 'info': ('info', 'INFO')}
STATE = {
    'open': ('neutral', 'OPEN'),
    'acknowledged': ('waiting', 'ACKNOWLEDGED'),
    'resolved': ('ok', 'RESOLVED'),
    'silenced': ('off', 'SILENCED'),
}


def sev(s, solid=False):
    tone, label = SEV[s]
    return f'<span class="sy-badge {tone}{" solid" if solid else ""}">{label}</span>'


def state(s):
    tone, label = STATE[s]
    return f'<span class="sy-badge {tone}">{label}</span>'


def cell(label, content, cls=''):
    return f'<span role="cell"{f" class=\"{cls}\"" if cls else ""}><span class="sy-cell-label">{label}</span>{content}</span>'


def stack(label, main, small):
    return f'<span role="cell" class="cell-stack"><span class="sy-cell-label">{label}</span><span>{main}</span><small>{small}</small></span>'


# ---------------------------------------------------------------- 1. alerts
ALERTS_OPEN = [
    # severity, state, product, title, subject, kind/cond, since, count, recipients, row tone, href
    ('critical', 'open', 'tollbooth', '5xx rate above 5 % on an endpoint', 'GET /catalog/products · 7.9 %', 'state · for 25 min', '13:41', '—', '#ops-teams · 2 people', 'bad'),
    ('critical', 'acknowledged', 'fluxx', 'Workflow fails', 'orders_sync · ERP timeout', 'event · 4 in 1 h', '13:12', '4', '#ops-teams · ops@demo.test', ''),
    ('warning', 'open', 'headway', 'Job failed', 'app:import-prices · Erp\\TimeoutException', 'event · 2 in 24 h', '06:04', '2', 'suite admins', 'warn'),
    ('warning', 'silenced', 'headway', 'Run missed', 'contacts_export · 14:00', 'event · 1', '14:01', '1', 'suite admins · silenced until 16:00', ''),
    ('info', 'open', 'tollbooth', 'API key expiring', 'partner-acme · in 9 days', 'state · 9 days left', '08:00', '—', 'support@acme.example', ''),
]
ALERTS_RESOLVED = [
    ('warning', 'kit', 'Health check critical', 'messenger worker · back to normal after 6 min', '10:56 → 11:02'),
    ('critical', 'fluxx', 'No live worker', 'fluxx_async · back to normal after 42 min', '08:30 → 09:12'),
    ('warning', 'fluxx', 'Run stuck', 'stock_import #01JD8K · resolved by hand by admin@demo.test', 'yesterday 17:20 → 17:45'),
]


def alerts_screen():
    rows = []
    for s, st, p, title, subject, cond, since, count, rec, tone in ALERTS_OPEN:
        muted = ' sy-mu' if st == 'silenced' else ''
        rows.append(f'''<a class="sy-tr{(" " + tone) if tone else ""}" role="row" href="#alert-detail">{cell('Severity', sev(s))}
<span role="cell" class="cell-stack"><span class="sy-cell-label">Alert</span><span class="strong{muted}">{title}</span><small>{subject}</small></span>
{cell('Product', prod(p))}
{cell('State', state(st))}
{stack('Condition', cond.split(' · ')[1], cond.split(' · ')[0])}
{stack('Since', since, 'last 14:02' if count not in ('—', '1') else ('ongoing' if count == '—' else 'once'))}
{cell('Notified', f'<span style="white-space:normal">{rec}</span>')}</a>''')
    resolved = []
    for s, p, title, subject, span in ALERTS_RESOLVED:
        resolved.append(f'''<a class="sy-tr" role="row" href="#alert-detail">{cell('Severity', sev(s))}
<span role="cell" class="cell-stack"><span class="sy-cell-label">Alert</span><span class="strong sy-mu">{title}</span><small>{subject}</small></span>
{cell('Product', prod(p))}
{cell('State', state('resolved'))}
{cell('Condition', '<span class="sy-mu">—</span>')}
{stack('Open', span.split(' → ')[0], '→ ' + span.split(' → ')[1])}
{cell('Notified', '<span class="sy-mu">opened · resolved</span>')}</a>''')
    cols = '--cols:110px minmax(260px,1.8fr) 130px 140px 130px 120px minmax(180px,1.1fr);--min:1100px'
    return f'''{top([('flagman', '#alerts'), ('alerts', '#alerts')], 'Filter by title, subject or rule')}
<div class="sy-head">
<div><h1>Alerts</h1><div class="sub">5 open · 2 critical · 1 acknowledged · 1 silenced · worst first</div></div>
<div class="sy-actions"><a class="sy-btn" href="#silences">{ic('mute')}Silence…</a></div>
</div>
<div class="sy-stats">
<div class="sy-stat"><div class="sy-th">Open</div><div class="v">5</div></div>
<div class="sy-stat"><div class="sy-th">Critical open</div><div class="v" style="color:var(--sy-bad)">2</div></div>
<div class="sy-stat"><div class="sy-th">Notifications · 24h</div><div class="v">31 <small>1 failed</small></div></div>
<div class="sy-stat"><div class="sy-th">Time to acknowledge · 7d</div><div class="v">11 min <small>median</small></div></div>
</div>
<div class="sy-filters">
<button class="sy-flt on" type="button">state <b>open</b> {ic('chevron')}</button>
<button class="sy-flt" type="button">severity {ic('chevron')}</button>
<button class="sy-flt" type="button">product {ic('chevron')}</button>
<button class="sy-flt" type="button">rule {ic('chevron')}</button>
<label class="sy-check" style="margin-left:auto;font:12px var(--sy-mono);color:var(--sy-muted)"><input type="checkbox" checked> show silenced</label>
</div>
<section class="sy-panel">
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="{cols}">
<div class="sy-tr head" role="row"><span role="columnheader"><a class="sy-sort on" href="#alerts">Severity ↓</a></span><span role="columnheader">Alert · subject</span><span role="columnheader">Product</span><span role="columnheader">State</span><span role="columnheader">Condition</span><span role="columnheader"><a class="sy-sort" href="#alerts">Since</a></span><span role="columnheader">Notified</span></div>
{''.join(rows)}
<div class="sy-group" role="row">Resolved · last 24 h<span class="n">3</span></div>
{''.join(resolved)}
</div>
</div>
<div class="sy-foot"><span>open first by severity, then resolved in the last 24 h · refreshes live</span><a href="#alerts">all resolved alerts →</a></div>
</section>'''


# ---------------------------------------------------------------- 2. alert detail
def alert_screen():
    occ = [
        ('14:02', 'bad', 'run <a href="#alert-detail">#01JDB4R2</a> failed at step <b>push_erp</b>: Erp\\TimeoutException after 240 s'),
        ('13:58', 'waiting', '<b>acknowledged</b> by ops@demo.test · “ERP is slow since 13:00, calling their support”'),
        ('13:47', 'bad', 'run <a href="#alert-detail">#01JDB2KQ</a> failed at step <b>push_erp</b>: Erp\\TimeoutException after 240 s'),
        ('13:31', 'bad', 'run <a href="#alert-detail">#01JDAZM0</a> failed at step <b>push_erp</b>: Erp\\TimeoutException after 240 s · <b>2 in 1 h: alert opened</b>'),
        ('13:12', 'bad', 'run <a href="#alert-detail">#01JDAX7C</a> failed at step <b>push_erp</b>: Erp\\TimeoutException after 240 s'),
    ]
    feed = ''.join(f'<div class="sy-feed-row"><time>{t}</time><span class="sy-dot {tone}"></span><span>{txt}</span></div>' for t, tone, txt in occ)
    notifs = [
        ('13:31', 'opened', 'teams · ops_teams', '#ops-teams', 'ok', 'SENT'),
        ('13:31', 'opened', 'email', 'ops@demo.test', 'ok', 'SENT'),
        ('13:31', 'opened', 'email', 'admin@demo.test', 'ok', 'SENT · CRITICAL'),
        ('13:31', 'opened', 'slack · slack_dev', '#dev-alerts', 'bad', 'FAILED · 3 TRIES'),
    ]
    nrows = ''.join(f'''<div class="sy-tr" role="row">{cell('At', t)}{cell('Why', why)}{cell('Channel', ch)}{cell('To', to)}{cell('Status', f'<span class="sy-badge {tone}">{lab}</span>')}</div>''' for t, why, ch, to, tone, lab in notifs)
    return f'''{top([('flagman', '#alerts'), ('alerts', '#alerts'), ('workflow fails · orders_sync', '#alert')])}
<div class="sy-head">
<div><h1>Workflow fails · orders_sync {sev('critical', True)} {state('acknowledged')}</h1><div class="sub">{prod('fluxx')} · rule <a href="#rule">Workflow failures</a> · key <span class="sy-m">fluxx.run.failed · workflow=orders_sync</span></div></div>
<div class="sy-actions">
<button class="sy-btn" type="button" disabled>{ic('check')}Acknowledged</button>
<button class="sy-btn" type="button">{ic('check')}Resolve</button>
<button class="sy-btn" type="button">{ic('mute')}Silence…</button>
</div>
</div>
<div class="sy-notice"><span class="sy-dot waiting"></span><div><b>ops@demo.test is on it</b> since 13:58: “ERP is slow since 13:00, calling their support”. Later notifications say so. The alert resolves itself after <b>1 h without a failure</b> (the rule's window), or by hand.</div></div>
<div class="mk-cols">
<div>
<section class="sy-panel">
<div class="sy-ph"><h2>Subject</h2></div>
<div class="sy-kv" style="padding:16px 20px">
<span>Product</span><span>fluxx</span>
<span>Subject</span><span><a href="#alert-detail">workflow orders_sync {ic('external')}</a></span>
<span>Last message</span><span>step push_erp failed: Erp\\TimeoutException after 240 s</span>
<span>Occurrences</span><span>4 · first 13:12 · last 14:02</span>
<span>Opened</span><span>13:31 · 2 failures in 1 h</span>
<span>Severity</span><span>critical · from the rule</span>
<span>Attributes</span><span>workflow=orders_sync · category=business</span>
</div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Notifications <small>sent when it opens, gets worse or is resolved</small></h2></div>
<div class="sy-table-wrap"><div class="sy-table" role="table" style="--cols:56px 70px minmax(110px,1fr) minmax(110px,1fr) 170px;--min:560px">
<div class="sy-tr head" role="row"><span role="columnheader">At</span><span role="columnheader">Why</span><span role="columnheader">Channel</span><span role="columnheader">To</span><span role="columnheader">Status</span></div>
{nrows}
</div></div>
<div class="sy-foot"><span>admin@demo.test muted fluxx (screen 7) but still gets it: critical · a warning would show SKIPPED · PREFERENCES</span></div>
</section>
</div>
<section class="sy-panel">
<div class="sy-ph"><h2>Timeline <small>occurrences and actions, newest first</small></h2></div>
<div class="sy-feed">{feed}</div>
<div class="sy-facts"><span>window <b>1 h</b></span><span>threshold <b>2 events</b></span><span>grouped <b>per workflow</b></span><span>quiet period to resolve <b>1 h</b></span></div>
</section>
</div>'''


# ---------------------------------------------------------------- 3. rules
RULES = [
    # name, default?, product, type, condition, severity, recipients, last alert, enabled
    ('Any critical health check', 'kit', 'kit', 'health.check.critical', 'lasts 2 min', 'critical', 'suite admins', 'today 10:56', True),
    ('Workflow failures · business', '', 'fluxx', 'fluxx.run.failed', '≥ 2 in 1 h · workflow in [orders_sync, stock_import]', 'critical', '#ops-teams · ops@demo.test', 'open since 13:31', True),
    ('Workflow failed', 'fluxx', 'fluxx', 'fluxx.run.failed', '≥ 1 · any workflow', 'warning', 'fluxx admins', 'today 13:12', True),
    ('No live worker', 'fluxx', 'fluxx', 'fluxx.worker.none', 'lasts 2 min', 'critical', 'suite admins', 'today 08:30', True),
    ('Run stuck', 'fluxx', 'fluxx', 'fluxx.run.stuck', 'lasts 10 min', 'warning', 'fluxx operators', 'yesterday', True),
    ('API error rate', '', 'tollbooth', 'tollbooth.endpoint.error_rate', '5xx &gt; 5 % · lasts 5 min · endpoint GET /catalog/*', 'critical', '#ops-teams · 2 people', 'open since 13:41', True),
    ('API key expiring', 'tollbooth', 'tollbooth', 'tollbooth.api_key.expiring', '≤ 14 days left', 'info', 'support@acme.example', 'open since 08:00', True),
    ('Job failed', 'headway', 'headway', 'headway.job.failed', '≥ 1', 'warning', 'suite admins', 'open since 06:04', True),
    ('Run missed', 'headway', 'headway', 'headway.run.missed', '≥ 1', 'warning', 'suite admins', 'silenced', True),
    ('Breaking change at deploy', 'tollbooth', 'tollbooth', 'tollbooth.deploy.breaking_change', '≥ 1', 'info', '—', 'never', False),
]


def rules_screen():
    rows = []
    for name, dflt, p, t, cond, s, rec, last, on in RULES:
        tag = ''
        mu = '' if on else ' sy-mu'
        rows.append(f'''<a class="sy-tr" role="row" href="#rule">
<span role="cell" class="cell-stack"><span class="sy-cell-label">Rule</span><span class="strong{mu}">{name}{tag}</span><small>{t}</small></span>
{cell('Product', prod(p))}
{cell('Condition', f'<span style="white-space:normal">{cond}</span>')}
{cell('Severity', sev(s))}
{cell('Recipients', f'<span style="white-space:normal">{rec}</span>')}
{cell('Last alert', last)}
{cell('Enabled', f'<label class="sy-check"><input type="checkbox"{" checked" if on else ""}><span class="sy-sr">enabled</span></label>')}</a>''')
    return f'''{top([('flagman', '#alerts'), ('rules', '#rules')], 'Filter by name or alert type')}
<div class="sy-head">
<div><h1>Rules</h1><div class="sub">10 rules · 1 disabled · created from this screen, stored in the database</div></div>
<div class="sy-actions"><a class="sy-btn pri" href="#rule">New rule</a></div>
</div>
<div class="sy-filters">
<button class="sy-flt" type="button">product {ic('chevron')}</button>
<button class="sy-flt" type="button">severity {ic('chevron')}</button>
<button class="sy-flt" type="button">origin {ic('chevron')}</button>
<button class="sy-flt" type="button">enabled {ic('chevron')}</button>
</div>
<section class="sy-panel">
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="--cols:minmax(250px,1.5fr) 120px minmax(220px,1.5fr) 100px minmax(160px,1fr) 130px 70px;--min:1120px">
<div class="sy-tr head" role="row"><span role="columnheader">Rule · alert type</span><span role="columnheader">Product</span><span role="columnheader">Condition</span><span role="columnheader">Severity</span><span role="columnheader">Recipients</span><span role="columnheader">Last alert</span><span role="columnheader">On</span></div>
{''.join(rows)}
</div>
</div>
<div class="sy-foot"><span>no rule exists after install: Flagman sends nothing until someone creates one</span></div>
</section>'''


# ---------------------------------------------------------------- 4. rule editor
def rule_screen():
    def chip(label, on=True):
        return f'<span class="sy-chip fm-pick{" on" if on else ""}">{label}{" ×" if on else ""}</span>'
    return f'''{top([('flagman', '#alerts'), ('rules', '#rules'), ('API error rate', '#rule')])}
<div class="sy-head">
<div><h1>API error rate</h1><div class="sub">created by admin@demo.test on 2026-11-20 · last changed 2026-11-26</div></div>
<div class="sy-actions"><button class="sy-btn" type="button">Duplicate</button><button class="sy-btn dng" type="button">Delete</button></div>
</div>
<div class="mk-cols">
<section class="sy-panel sy-form-panel" style="max-width:none">
<div class="sy-ph"><h2>Rule</h2></div>
<form class="sy-form" style="padding:18px 20px">
<div class="sy-field"><label>Name</label><input value="API error rate"></div>
<div class="sy-field"><label>Alert type</label><select><optgroup label="tollbooth"><option selected>tollbooth.endpoint.error_rate · 5xx rate on an endpoint (state)</option><option>tollbooth.endpoint.latency · p95 latency on an endpoint (state)</option><option>tollbooth.consumer.quota · consumer near its quota (state)</option></optgroup><optgroup label="fluxx"><option>fluxx.run.failed · run failed (event)</option></optgroup><optgroup label="headway"><option>headway.job.failed · job failed (event)</option></optgroup></select><small>the catalog of what installed products can emit · this one is a <b>state</b>: asked again every minute</small></div>
<div class="sy-field"><label>Filters</label>
<div class="sy-kv" style="grid-template-columns:110px minmax(0,1fr);align-items:center">
<span>endpoint</span><span class="fm-picks">{chip('GET /catalog/products')}{chip('GET /catalog/categories')}{chip('+ add', False)}</span>
<span>consumer</span><span class="fm-picks">{chip('any', False)}</span>
</div><small>real choices from tollbooth: its endpoints and consumers</small></div>
<div class="sy-field"><label>Condition</label>
<div class="fm-inline">5xx rate above <input value="5" style="width:64px"> % for at least <input value="5 min" style="width:90px"></div>
<small>a state alert opens once the state has lasted this long, and resolves itself when it is ok again</small></div>
<div class="sy-field"><label>Severity</label><div class="sy-segs" role="group"><button class="sy-seg" type="button">info</button><button class="sy-seg" type="button">warning</button><button class="sy-seg" type="button" aria-pressed="true">critical</button></div></div>
<div class="sy-field"><label>Grouping</label><div class="sy-segs" role="group"><button class="sy-seg" type="button" aria-pressed="true">one alert per endpoint</button><button class="sy-seg" type="button">one alert for the rule</button></div></div>
<div class="sy-field"><label>Recipients</label>
<div class="sy-kv" style="grid-template-columns:110px minmax(0,1fr);align-items:center">
<span>users</span><span class="fm-picks">{chip('ops@demo.test')}{chip('role: tollbooth operators')}{chip('+ user or role', False)}</span>
<span>emails</span><span class="fm-picks">{chip('oncall@demo.test')}{chip('+ address', False)}</span>
<span>channels</span><span class="fm-picks"><label class="sy-check"><input type="checkbox" checked>ops_teams <span class="sy-mu">· teams</span></label><label class="sy-check"><input type="checkbox">slack_dev <span class="sy-mu">· slack</span></label><label class="sy-check"><input type="checkbox">pager_webhook <span class="sy-mu">· webhook</span></label></span>
</div><small>users get it according to their own preferences, except critical alerts · emails and channels always get it</small></div>
<label class="sy-switch"><input type="checkbox" checked><span class="knob"></span><span class="txt"><b>Send when resolved</b><small>“back to normal after 42 min”, on the same recipients</small></span></label>
<div class="sy-form-actions"><button class="sy-btn pri" type="button">Save the rule</button><a class="sy-btn ghost" href="#rules">Cancel</a></div>
</form>
</section>
<div>
<section class="sy-panel">
<div class="sy-ph"><h2>In words</h2></div>
<div style="padding:16px 20px;font-size:14px;line-height:1.6">When a <b>tollbooth</b> endpoint among <b>GET /catalog/products, GET /catalog/categories</b> has a 5xx rate above <b>5 %</b> for <b>5 minutes</b>, open one <b>critical</b> alert per endpoint and notify <b>#ops-teams</b>, <b>ops@demo.test</b>, <b>tollbooth operators</b> and <b>oncall@demo.test</b>; tell them again when it is back to normal.</div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Last 30 days <small>alerts from this rule</small></h2></div>
<div class="sy-feed">
<div class="sy-feed-row"><time>11-28</time><span class="sy-dot bad"></span><span><a href="#alert-detail">GET /catalog/products · open since 13:41</a></span></div>
<div class="sy-feed-row"><time>11-24</time><span class="sy-dot ok"></span><span>GET /catalog/products · 18 min</span></div>
<div class="sy-feed-row"><time>11-21</time><span class="sy-dot ok"></span><span>GET /catalog/categories · 7 min</span></div>
</div>
</section>
</div>
</div>'''


# ---------------------------------------------------------------- 5. silences
def silences_screen():
    return f'''{top([('flagman', '#alerts'), ('silences', '#silences')])}
<div class="sy-head">
<div><h1>Silences</h1><div class="sub">silenced alerts still open and resolve; they only send nothing</div></div>
</div>
<div class="mk-cols">
<section class="sy-panel sy-form-panel" style="max-width:none">
<div class="sy-ph"><h2>New silence</h2></div>
<form class="sy-form" style="padding:18px 20px">
<div class="sy-field"><label>Silence</label><div class="sy-segs" role="group"><button class="sy-seg" type="button">everything</button><button class="sy-seg" type="button" aria-pressed="true">a rule</button><button class="sy-seg" type="button">one alert</button></div></div>
<div class="sy-field"><label>Rule</label><select><option>Run missed · headway</option><option>Job failed · headway</option></select></div>
<div class="sy-field"><label>Until</label><div class="sy-segs" role="group"><button class="sy-seg" type="button">1 h</button><button class="sy-seg" type="button" aria-pressed="true">today 16:00</button><button class="sy-seg" type="button">tomorrow 08:00</button><button class="sy-seg" type="button">date…</button></div></div>
<div class="sy-field"><label>Reason</label><input value="ERP maintenance, exports paused"><small>required · shown on the silenced alerts</small></div>
<div class="sy-form-actions"><button class="sy-btn pri" type="button">{ic('mute')}Silence</button></div>
</form>
</section>
<div>
<section class="sy-panel">
<div class="sy-ph"><h2>Active <small>1</small></h2></div>
<div class="sy-table-wrap"><div class="sy-table" role="table" style="--cols:minmax(160px,1fr) minmax(160px,1.2fr) 110px 90px 90px;--min:640px">
<div class="sy-tr head" role="row"><span role="columnheader">Scope</span><span role="columnheader">Reason · by</span><span role="columnheader">Until</span><span role="columnheader">Held back</span><span role="columnheader"></span></div>
<div class="sy-tr" role="row"><span role="cell" class="cell-stack"><span class="sy-cell-label">Scope</span><span class="strong">rule · Run missed</span><small>{prod('headway')}</small></span>
{stack('Reason', 'ERP maintenance, exports paused', 'admin@demo.test · 13:50')}
{stack('Until', 'today 16:00', 'in 1 h 54')}
{cell('Held back', '1 alert')}
{cell('', '<button class="sy-btn sm" type="button">End now</button>')}</div>
</div></div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Past <small>30 days</small></h2></div>
<div class="sy-feed">
<div class="sy-feed-row"><time>11-25</time><span class="sy-dot off"></span><span><b>everything</b> · 22:00 → 23:30 · deploy 4.12 · admin@demo.test · 6 alerts held back</span></div>
<div class="sy-feed-row"><time>11-19</time><span class="sy-dot off"></span><span><b>alert</b> API key expiring · partner-sandbox · until expiry · ops@demo.test · ended by hand</span></div>
</div>
</section>
</div>
</div>'''


# ---------------------------------------------------------------- 6. channels
def channels_screen():
    chans = [
        ('email', 'mailer', 'host Mailer · from alerts@demo.test', '7 rules', 'ok', 'today 14:01 · sent', ''),
        ('ops_teams', 'microsoft teams', 'FLAGMAN_TEAMS_OPS_DSN', '3 rules', 'ok', 'today 13:41 · sent', ''),
        ('slack_dev', 'slack', 'FLAGMAN_SLACK_DEV_DSN', '1 rule', 'bad', 'today 13:31 · failed 3 times: channel_not_found', 'bad'),
        ('pager_webhook', 'webhook', 'FLAGMAN_PAGER_WEBHOOK_URL · through signalbox if installed', '0 rules', 'neutral', 'never used', ''),
    ]
    rows = ''.join(f'''<div class="sy-tr{(" " + tone) if tone else ""}" role="row">
<span role="cell" class="cell-stack"><span class="sy-cell-label">Channel</span><span class="strong">{n}</span><small>{t}</small></span>
{cell('Config', f'<span class="sy-m" style="white-space:normal">{dsn}</span>')}
{cell('Used by', used)}
{cell('Last delivery', f'<span class="sy-dot {st}"></span> <span style="white-space:normal">{last}</span>')}
{cell('', f'<button class="sy-btn sm" type="button" style="white-space:nowrap">{ic("send")}Send a test</button>')}</div>''' for n, t, dsn, used, st, last, tone in chans)
    return f'''{top([('flagman', '#alerts'), ('channels', '#channels')])}
<div class="sy-head">
<div><h1>Channels</h1><div class="sub">4 channels · declared in configuration, their secrets stay in the environment</div></div>
</div>
<div class="sy-notice bad"><span class="sy-dot bad"></span><div><b>slack_dev failed its last 3 sends</b> (channel_not_found). 1 notification was not delivered: <a href="#alert-detail">Workflow fails · orders_sync</a>.</div></div>
<section class="sy-panel">
<div class="sy-table-wrap"><div class="sy-table" role="table" style="--cols:minmax(170px,1fr) minmax(240px,1.4fr) 90px minmax(220px,1.4fr) 150px;--min:980px">
<div class="sy-tr head" role="row"><span role="columnheader">Channel · transport</span><span role="columnheader">Config</span><span role="columnheader">Used by</span><span role="columnheader">Last delivery</span><span role="columnheader"></span></div>
{rows}
</div></div>
<div class="sy-foot"><span>users and free email addresses are chosen in each rule; only chat and webhook targets are declared here</span></div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Adding a channel <small>config/packages/flagman.yaml</small></h2></div>
<pre class="sy-code" style="margin:0;padding:16px 20px">flagman:
    channels:
        ops_teams: '%env(FLAGMAN_TEAMS_OPS_DSN)%'     # microsoftteams://…
        slack_dev: '%env(FLAGMAN_SLACK_DEV_DSN)%'     # slack://TOKEN@default?channel=dev-alerts
        pager_webhook: '%env(FLAGMAN_PAGER_WEBHOOK_URL)%'</pre>
</section>'''


# ---------------------------------------------------------------- 7. my notifications
def me_screen():
    return f'''{top([('switchyard', '#me'), ('my account', '#me'), ('notifications', '#me')])}
<div class="sy-head">
<div><h1>My notifications</h1><div class="sub">admin@demo.test · applies whenever a rule sends to you · from the user menu of the suite bar</div></div>
</div>
<div class="mk-cols">
<section class="sy-panel sy-form-panel" style="max-width:none">
<div class="sy-ph"><h2>Preferences</h2></div>
<form class="sy-form" style="padding:18px 20px">
<div class="sy-field"><label>Send me</label><div class="sy-segs" role="group"><button class="sy-seg" type="button">everything</button><button class="sy-seg" type="button" aria-pressed="true">warning and above</button><button class="sy-seg" type="button">critical only</button></div><small>critical alerts always reach you</small></div>
<div class="sy-field"><label>Mute products</label>
<div class="fm-picks" style="gap:8px 20px"><label class="sy-check"><input type="checkbox" checked>{prod('fluxx')}</label><label class="sy-check"><input type="checkbox">{prod('tollbooth')}</label><label class="sy-check"><input type="checkbox">{prod('headway')}</label><label class="sy-check"><input type="checkbox">{prod('kit')}</label></div>
<small>muted: non-critical alerts from that product are not sent to you</small></div>
<div class="sy-field"><label>Delivery</label>
<label class="sy-check"><input type="radio" name="d" checked>email to admin@demo.test</label>
<label class="sy-check sy-mu"><input type="radio" name="d" disabled>direct message on Slack or Teams <span class="sy-tag">LATER</span></label></div>
<div class="sy-form-actions"><button class="sy-btn pri" type="button">Save</button></div>
</form>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Rules that send to you <small>4</small></h2></div>
<div class="sy-feed">
<div class="sy-feed-row" style="grid-template-columns:10px minmax(0,1fr) auto"><span class="sy-dot bad"></span><span>Any critical health check · as suite admin</span><span class="sy-mu">sent</span></div>
<div class="sy-feed-row" style="grid-template-columns:10px minmax(0,1fr) auto"><span class="sy-dot bad"></span><span>No live worker · fluxx · as suite admin</span><span class="sy-mu">sent · critical</span></div>
<div class="sy-feed-row" style="grid-template-columns:10px minmax(0,1fr) auto"><span class="sy-dot warning"></span><span>Workflow failed · fluxx · as fluxx admin</span><span class="sy-mu">muted</span></div>
<div class="sy-feed-row" style="grid-template-columns:10px minmax(0,1fr) auto"><span class="sy-dot warning"></span><span>Job failed · headway · as suite admin</span><span class="sy-mu">sent</span></div>
</div>
<div class="sy-foot"><span>what you would get with these preferences</span></div>
</section>
</div>'''


# ---------------------------------------------------------------- 8. email
def email_screen():
    return f'''<div class="fm-mail">
<div class="fm-mail-head"><div><b>From</b> Flagman &lt;alerts@demo.test&gt;</div><div><b>To</b> ops@demo.test</div><div><b>Subject</b> [CRITICAL] fluxx · Workflow fails · orders_sync</div></div>
<div class="fm-mail-body">
<div class="fm-mail-band"></div>
<p style="margin:0 0 4px;font:600 11px var(--sy-mono);color:var(--sy-bad)">CRITICAL · OPENED</p>
<h2 style="margin:0 0 14px;font:600 20px var(--sy-sans)">Workflow fails · orders_sync</h2>
<p style="margin:0 0 16px">2 failures in 1 hour on <a href="#alert-detail">workflow orders_sync</a> (fluxx).</p>
<div class="sy-kv" style="margin-bottom:18px"><span>Last message</span><span>step push_erp failed: Erp\\TimeoutException after 240 s</span><span>First seen</span><span>2026-11-28 13:12</span><span>Last seen</span><span>2026-11-28 13:31</span><span>Occurrences</span><span>2</span><span>Rule</span><span>Workflow failures · business</span></div>
<p style="margin:0 0 20px"><a class="sy-btn pri" href="#alert-detail">Acknowledge</a> <a class="sy-btn" href="#alert-detail">Open the alert</a></p>
<p style="margin:0;font-size:12px;color:var(--sy-muted)">Sent by Flagman on demo.test (prod) because a rule targets you. <a href="#me">Change my notifications</a></p>
</div>
</div>'''


# ---------------------------------------------------------------- 9. health
def health_screen():
    checks = [
        ('ok', 'evaluation tick', 'Last tick 12 s ago, triggered by headway (every minute)'),
        ('ok', 'event queue', 'flagman_events is consumed: 1 worker, 0 messages waiting'),
        ('warning', 'channel deliveries', 'slack_dev failed its last 3 sends: channel_not_found'),
        ('ok', 'links', 'router default_uri is https://ops.demo.test: notifications can link back'),
        ('ok', 'mailer', 'Mailer is configured; sender alerts@demo.test'),
        ('info', 'silences', '1 active silence: rule Run missed, until 16:00'),
    ]
    rows = ''.join(f'<div class="sy-check-row{(" " + t) if t in ("warning", "bad") else ""}"><span class="sy-dot {t}"></span><span class="n">{n}</span><span>{d}</span><a class="t" href="#health">details →</a></div>' for t, n, d in checks)
    return f'''{top([('flagman', '#alerts'), ('health', '#health')])}
<div class="sy-head">
<div><h1>Health</h1><div class="sub">who watches the watcher · 6 checks · 1 warning · part of the suite health page</div></div>
<div class="sy-actions"><a class="sy-btn" href="#health">suite health →</a></div>
</div>
<section class="sy-panel"><div class="sy-checks">{rows}</div></section>
<div class="sy-notice"><span class="sy-dot info"></span><div>If the tick stops for 5 minutes this check turns <b>critical</b>, and Flagman can no longer tell anyone. The last line of defence is an external monitor polling <span class="sy-m">/switchyard/health.json</span> (HTTP 503 when critical).</div></div>'''


# ---------------------------------------------------------------- page
CSS = '''
body{margin:0;background:#101113;color:#e8e6e1}
.mk-top{position:sticky;top:0;z-index:50;display:flex;flex-wrap:wrap;gap:12px 24px;align-items:center;padding:12px 32px;background:#16181a;border-bottom:1px solid #33363a}
.mk-top h1{margin:0;font:600 15px Inter,sans-serif}
.mk-top nav{display:flex;flex-wrap:wrap;gap:4px 14px;font:12px 'JetBrains Mono',monospace}
.mk-top nav a{color:#c9c5bc;text-decoration:none}
.mk-top nav a:hover{color:#fff}
.mk-theme{margin-left:auto;display:flex;border:1px solid #44474b}
.mk-theme button{height:28px;padding:0 12px;background:none;border:0;color:#a6a29a;font:12px 'JetBrains Mono',monospace;cursor:pointer}
.mk-theme button[aria-pressed=true]{background:#33363a;color:#fff}
.mk-sec{padding:40px 32px 8px;max-width:1440px;margin:0 auto}
.mk-sec h2{margin:0 0 6px;font:600 20px Inter,sans-serif}
.mk-sec p{margin:0;max-width:980px;font:14px/1.55 Inter,sans-serif;color:#b9b5ad}
.mk-sec p code,.mk-end code{font:12px 'JetBrains Mono',monospace;color:#e8e6e1}
.mk-frame{max-width:1440px;margin:16px auto 0;border:1px solid #3a3d41;box-shadow:0 20px 60px rgba(0,0,0,.4);overflow:hidden;background:var(--sy-bg);color:var(--sy-text);font-family:var(--sy-sans)}
.mk-frame .sy-app{min-height:0}
.mk-ask{margin:16px 0 0;padding:14px 18px;border:1px dashed #5b5f64;font:13px/1.6 Inter,sans-serif;color:#d6d2ca;max-width:980px}
.mk-ask b{color:#fff}
.mk-ask ol{margin:6px 0 0;padding-left:20px}
.mk-end{padding:48px 32px 80px;max-width:1440px;margin:0 auto;font:14px/1.7 Inter,sans-serif;color:#d6d2ca}
.mk-end h2{margin:0 0 10px;font:600 20px Inter,sans-serif;color:#fff}
.mk-end table{border-collapse:collapse;font:12px 'JetBrains Mono',monospace;margin-bottom:12px}
.mk-end td,.mk-end th{border:1px solid #3a3d41;padding:6px 10px;text-align:left}
.mk-pill{display:inline-block;margin-left:8px;font:500 11px 'JetBrains Mono',monospace;color:#a6a29a;border:1px solid #44474b;padding:1px 6px;vertical-align:2px}
.mk-new{display:inline-block;font:600 10px 'JetBrains Mono',monospace;color:#1b1406;background:#f0b429;padding:1px 5px;margin-left:6px;vertical-align:2px}
.mk-mark{flex:none;vertical-align:middle}
.mk-cols{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:24px;align-items:start}
.mk-cols>div>.sy-panel{margin-bottom:24px}
.mk-cols .sy-panel{margin-bottom:0}
.mk-cols>div>.sy-panel:last-child{margin-bottom:0}

/* Proposed for switchyard-ui or flagman (fm-) */
.mk-frame .sy-chip{white-space:nowrap}
.fm-prod{display:inline-flex;gap:6px;align-items:center;font:12px var(--sy-mono)}
.fm-picks{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.fm-pick{cursor:pointer}
.fm-pick:not(.on){background:none;border:1px dashed var(--sy-line-strong);color:var(--sy-muted)}
.fm-inline{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:13px}
.fm-inline input{height:32px}
.sy-bar-alerts{display:inline-flex;gap:8px;align-items:center;font:12px var(--sy-mono);color:var(--sy-bad);text-decoration:none;padding:0 10px;margin-left:auto}
.sy-bar-alerts+.sy-bar-health{margin-left:0}
.sy-tr.warn>*{background:var(--sy-row-warn)}
.fm-mail{max-width:720px;margin:16px auto 0;border:1px solid #3a3d41;background:var(--sy-bg);color:var(--sy-text);font:14px/1.55 var(--sy-sans)}
.fm-mail-head{padding:12px 20px;border-bottom:1px solid var(--sy-line);font:12px/1.8 var(--sy-mono);color:var(--sy-muted)}
.fm-mail-head b{display:inline-block;width:70px;color:var(--sy-faint);font-weight:400}
.fm-mail-body{position:relative;padding:28px 32px 24px 36px}
.fm-mail-band{position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--sy-bad)}
'''


def page():
    screens = [
        ('alerts', '1 · Alerts', '/switchyard/flagman/alerts',
         'Open alerts first, worst severity on top, then those resolved in the last 24 h. One row per problem (an alert groups its occurrences). The suite bar gets a red <b>2 critical</b> link next to health, and the side menu counts open critical alerts.',
         frame('alerts', alerts_screen()),
         ['A critical-alerts link in the suite bar (proposed, it needs a small hook in the kit), or only the counter in Flagman\'s side menu?',
          'Acknowledged shown in violet (waiting tone: someone is on it), and silenced in off grey: OK?',
          'The “time to acknowledge” stat: useful, or drop it in V1?']),
        ('alert-detail', '2 · Alert', '/switchyard/flagman/alerts/{id}',
         'One alert: its subject with a link back to the product, the timeline of occurrences and actions, every notification sent with its status (including skipped by preferences and failed sends), and the actions acknowledge, resolve, silence.',
         frame('alerts', alert_screen()),
         ['Acknowledge with an optional note (proposed), or a plain button?',
          'Confirmation level: none for acknowledge, confirm for resolve (proposed)?']),
        ('rules', '3 · Rules', '/switchyard/flagman/rules',
         'Every rule, from the database, all created from the screens: nothing is created at install. The checkbox enables or disables a rule in place.',
         frame('rules', rules_screen()),
         ['Decided: no rule is created at install. Offer “suggested rules” from the installed products, added in one click (proposed)?']),
        ('rule', '4 · Rule editor', '/switchyard/flagman/rules/{id}',
         'The alert type comes from the catalog of installed products; filters offer real choices (endpoints, workflows, jobs). Recipients mix users or roles, free addresses and channels. A sentence restates the rule in words, and the side shows its recent alerts.',
         frame('rules', rule_screen()),
         ['Thresholds of states (Tollbooth\'s error rate here): set in the rule (shown,) or fixed by the product?',
          'Recipients by role (“tollbooth operators”) as well as by user (shown)?',
          'Decided: no escalation for now.']),
        ('silences', '5 · Silences', '/switchyard/flagman/silences',
         'Create a silence for everything, a rule or one alert, until a time, with a required reason; see the active and past ones and end one now.',
         frame('silences', silences_screen()),
         ['Also offer “Silence…” from the alert page prefilled with that alert (proposed)?']),
        ('channels', '6 · Channels', '/switchyard/flagman/channels',
         'Channels are declared in configuration with a Notifier DSN from the environment; the screen lists them, shows the last delivery and offers <b>Send a test</b>. Email is always there through the host\'s Mailer.',
         frame('channels', channels_screen()),
         ['Channels from configuration only (shown, secrets out of the DB), or also created from this screen with an encrypted secret?']),
        ('me', '7 · My notifications', '/switchyard/me/notifications',
         'Per-user preferences, reached from the user menu of the suite bar (a kit page that Flagman fills). Minimum severity, muted products, delivery. Critical alerts always get through. The side shows what the user would receive.',
         frame('alerts', me_screen()),
         ['Page in the kit\'s user area (shown, path under /switchyard/me), or a Flagman page?']),
        ('email', '8 · Email notification', 'Mailer · HTML',
         'What arrives in a mailbox when an alert opens: severity, product, title, subject with an absolute link, first and last seen, count, last message, and a link to acknowledge.',
         email_screen(),
         ['Acknowledge from the email: one-click signed link (proposed), or open the alert and click there?']),
        ('health', '9 · Health', '/switchyard/flagman/health',
         'Flagman\'s own checks, also on the suite health page.',
         frame('health', health_screen()),
         []),
    ]
    nav = ''.join(f'<a href="#{a}">{t}</a>' for a, t, *_ in screens) + '<a href="#decisions">Tones</a>'
    body = ''.join(section(a, t, p, i) + f + (ask(q) if q else '') for a, t, p, i, f, q in screens)
    sev_rows = ''.join(f'<tr><td>{k}</td><td>{v[0]}</td><td>{sev(k)}</td></tr>' for k, v in SEV.items())
    st_rows = ''.join(f'<tr><td>{k}</td><td>{v[0]}</td><td>{state(k)}</td></tr>' for k, v in STATE.items())
    return f'''<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Flagman screens · mockup</title>
<link rel="stylesheet" href="{CSS_HREF}">
<style>{CSS}</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" style="position:absolute" aria-hidden="true">
{symbols}
</svg>
<header class="mk-top">
<h1>Flagman · screens mockup</h1>
<nav aria-label="Screens">{nav}</nav>
<div class="mk-theme" role="group" aria-label="Theme of the screens"><button type="button" data-mk-theme="dark" aria-pressed="true">dark</button><button type="button" data-mk-theme="light" aria-pressed="false">light</button></div>
</header>
<div class="mk-sec"><p>Drawn with switchyard-ui's real stylesheet and icons inside the kit's shell, with the same demo day (14:06) as the Headway mockup: orders_sync keeps failing on an ERP timeout, Tollbooth's catalog returns 7.9 % of 5xx, Headway missed contacts_export. Product: <b>flagman</b>, menu Alerts · Rules · Silences · Channels · Health. Styles prefixed <code>fm-</code> and four icons (flag, mute, mail, send) are new.</p></div>
{body}
<section class="mk-end" id="decisions">
<h2>Tones (proposed)</h2>
<table><tr><th>severity</th><th>tone</th><th>badge</th></tr>{sev_rows}</table>
<table><tr><th>state</th><th>tone</th><th>badge</th></tr>{st_rows}</table>
<p>The severity carries the colour of a row; the state is a second badge. An open alert uses the neutral tone so the eye goes to the severity.</p>
</section>
<script>
document.querySelectorAll('[data-mk-theme]').forEach(function (button) {{
  button.addEventListener('click', function () {{
    document.documentElement.dataset.theme = button.dataset.mkTheme;
    document.querySelectorAll('[data-mk-theme]').forEach(function (b) {{ b.setAttribute('aria-pressed', String(b === button)); }});
  }});
}});
</script>
</body>
</html>
'''


(HERE / 'screens.html').write_text(page(), encoding='utf-8')
print('wrote', HERE / 'screens.html')
