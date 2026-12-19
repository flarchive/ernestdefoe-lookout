import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import SignInPrompt from './SignInPrompt';
import { closedPage, notOpen, NotOpenPage } from './NotOpen';
import Unavailable from './Unavailable';
import Bars from './Bars';
import { api, stateOf, tileColor, ago, certDays, type Row, typeLabel } from './api';

/** /lookout/m/:id: one monitor (mockup C). */
export default class MonitorPage extends Page {
  monitor: Row | null = null;
  missing = false;
  unavailable = false;
  busy = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    if (closedPage()) return;
    this.bodyClass = 'App--lookout';
    if (app.session.user) this.load();
  }

  async load() {
    const id = m.route.param('id');
    try {
      this.monitor = (await api<{ data: Row }>('GET', '/lookout-monitors/' + id)).data;
      app.setTitle(this.monitor.attributes.name);
      app.history.push('lookout-monitor', this.monitor.attributes.name);
    } catch (e: any) {
      if (e?.status === 503) this.unavailable = true;
      else this.missing = true;
    }
    m.redraw();
  }

  view() {
    if (notOpen()) return NotOpenPage();
    if (!app.session.user) {
      return (
        <PageStructure className="LookoutPage" sidebar={() => <IndexSidebar />}>
          <SignInPrompt />
        </PageStructure>
      );
    }
    if (this.unavailable) {
      return (
        <PageStructure className="LookoutPage" sidebar={() => <IndexSidebar />}>
          <Unavailable />
        </PageStructure>
      );
    }
    if (this.missing) {
      return (
        <PageStructure className="LookoutPage" sidebar={() => <IndexSidebar />}>
          <div className="Lookout-empty">
            <h3>404</h3>
            <Link href={app.route('ernestdefoe-lookout.dashboard')}>{app.translator.trans('ernestdefoe-lookout.forum.monitor.back')}</Link>
          </div>
        </PageStructure>
      );
    }
    return (
      <PageStructure className="LookoutPage" hero={() => this.hero()} sidebar={() => <IndexSidebar />} loading={!this.monitor}>
        {this.monitor ? this.content(this.monitor) : <LoadingIndicator />}
      </PageStructure>
    );
  }

  hero() {
    if (!this.monitor) return null;
    const a = this.monitor.attributes;
    const s = stateOf(a);
    return (
      <header className="Lookout-hero Lookout-hero--short">
        <div className="container">
          <Link className="Lookout-back" href={app.route('ernestdefoe-lookout.dashboard')}>
            {app.translator.trans('ernestdefoe-lookout.forum.monitor.back')}
          </Link>
          {this.heroHead(a)}
          <div className={'Lookout-statusChip Lookout-statusChip--' + s.kind}>
            <span className="Lookout-pulse" aria-hidden="true" />
            {s.label}
            {a.since ? ' · ' : null}
            {a.since
              ? a.state === 'down'
                ? app.translator.trans('ernestdefoe-lookout.forum.monitor.down_for', { time: ago(a.since) })
                : app.translator.trans('ernestdefoe-lookout.forum.monitor.up_for', { time: ago(a.since) })
              : null}
          </div>
        </div>
      </header>
    );
  }

  content(r: Row) {
    const a = r.attributes;
    return (
      <div className="Lookout-dash">
        {this.notices(a)}

        <div className="Lookout-split">
          <div className="Lookout-panel Lookout-chartPanel">
            <div className="Lookout-panelHead">
              <h2>{app.translator.trans('ernestdefoe-lookout.forum.monitor.response')}</h2>
              <span>{app.translator.trans('ernestdefoe-lookout.forum.monitor.last24')}</span>
            </div>
            {this.chart(a.series || [])}
          </div>
          {this.side(a)}
        </div>

        {this.incidentList(a)}
      </div>
    );
  }

  chart(series: { t: number; ms: number | null; fail: boolean }[]) {
    const W = 600,
      H = 170;
    const vals = series.map((p) => p.ms).filter((v): v is number => v !== null);
    if (!vals.length) return <p className="Lookout-help">—</p>;
    const max = Math.max(200, ...vals) * 1.15;
    const x = (i: number) => (i / Math.max(1, series.length - 1)) * W;
    const y = (v: number) => H - 14 - (v / max) * (H - 30);
    const pts = series.map((p, i) => (p.ms === null ? null : `${x(i).toFixed(1)},${y(p.ms).toFixed(1)}`)).filter(Boolean) as string[];
    const sorted = [...vals].sort((a, b) => a - b);
    const median = sorted[Math.floor(sorted.length / 2)];
    return (
      <div>
        <div className="Lookout-median">
          <strong>{median} ms</strong> {app.translator.trans('ernestdefoe-lookout.forum.monitor.median')}
        </div>
        <svg className="Lookout-chart" viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" role="img" aria-label={`${median} ms median`}>
          <defs>
            <linearGradient id="lookoutFill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stop-color="#6366f1" stop-opacity=".28" />
              <stop offset="1" stop-color="#6366f1" stop-opacity="0" />
            </linearGradient>
          </defs>
          {series.map((p, i) => (p.fail ? <rect x={x(i) - 3} y={8} width={6} height={H - 22} rx={2} className="Lookout-chartFail" /> : null))}
          <polygon
            fill="url(#lookoutFill)"
            points={`${pts[0].split(',')[0]},${H - 14} ${pts.join(' ')} ${pts[pts.length - 1].split(',')[0]},${H - 14}`}
          />
          <polyline fill="none" stroke="#6366f1" stroke-width="2.4" stroke-linejoin="round" points={pts.join(' ')} />
        </svg>
      </div>
    );
  }

  async togglePause() {
    if (!this.monitor) return;
    this.busy = true;
    const res = await api<{ data: Row }>(
      'PATCH',
      '/lookout-monitors/' + this.monitor.id,
      { paused: !this.monitor.attributes.paused },
      'lookout-monitors',
      this.monitor.id
    );
    this.monitor = { ...res.data, attributes: { ...this.monitor.attributes, ...res.data.attributes } };
    this.busy = false;
    m.redraw();
  }

  /** One click: community checks on or off for this monitor. */
  async toggleCommunity() {
    if (!this.monitor) return;
    const res = await api<{ data: Row }>(
      'PATCH',
      '/lookout-monitors/' + this.monitor.id,
      { community: !this.monitor.attributes.community },
      'lookout-monitors',
      this.monitor.id
    );
    this.monitor = { ...res.data, attributes: { ...this.monitor.attributes, ...res.data.attributes } };
    m.redraw();
  }

  async remove() {
    if (!this.monitor || !confirm(extractText(app.translator.trans('ernestdefoe-lookout.forum.monitor.delete_confirm')))) return;
    await api('DELETE', '/lookout-monitors/' + this.monitor.id);
    m.route.set(app.route('ernestdefoe-lookout.dashboard'));
  }

  notices(a: Record<string, any>) {
    return (
      <div className="Lookout-notices">
        {a.state === 'unverified' ? (
          <div className="Lookout-panel Lookout-panel--warn">
            <p>{app.translator.trans('ernestdefoe-lookout.forum.monitor.waiting_verify')}</p>
            <Link className="Button" href={app.route('ernestdefoe-lookout.add')}>
              {app.translator.trans('ernestdefoe-lookout.forum.add.step2')}
            </Link>
          </div>
        ) : null}

        {a.lastError && a.state !== 'up' ? (
          <div className="Lookout-panel Lookout-panel--bad">
            <h2>{app.translator.trans('ernestdefoe-lookout.forum.monitor.what_we_saw')}</h2>
            <p className="Lookout-saw">{a.lastDetail || a.lastError}</p>
          </div>
        ) : null}

        {a.type === 'heartbeat' && a.heartbeatUrl ? (
          <div className="Lookout-panel">
            <h2>{app.translator.trans('ernestdefoe-lookout.forum.monitor.heartbeat_url')}</h2>
            <pre className="Lookout-pre">{a.heartbeatUrl}</pre>
            <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.monitor.heartbeat_help', { url: a.heartbeatUrl })}</p>
          </div>
        ) : null}
      </div>
    );
  }

  side(a: Record<string, any>) {
    const days = certDays(a.certExpires);
    return (
      <div className="Lookout-side">
        <div className="Lookout-panel">
          <div className="Lookout-label">{app.translator.trans('ernestdefoe-lookout.forum.monitor.uptime')}</div>
          <div className="Lookout-big">{a.uptime24h == null ? '—' : a.uptime24h + '%'}</div>
          <Bars bars={a.bars} />
        </div>
        {days !== null ? (
          <div className="Lookout-panel">
            <div className="Lookout-label">{app.translator.trans('ernestdefoe-lookout.forum.monitor.cert')}</div>
            <div className={'Lookout-big' + (days < 14 ? ' is-warn' : '')}>
              {app.translator.trans('ernestdefoe-lookout.forum.monitor.cert_days', { days })}
            </div>
            <div className="Lookout-meter">
              <span style={{ width: Math.max(2, Math.min(100, (days / 90) * 100)) + '%' }} className={days < 14 ? 'is-warn' : ''} />
            </div>
          </div>
        ) : null}
      </div>
    );
  }

  incidentList(a: Record<string, any>) {
    return (
      <div className="Lookout-panel">
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.monitor.incidents')}</h2>
        {(a.incidents || []).length === 0 ? (
          <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.monitor.no_incidents')}</p>
        ) : (
          (a.incidents as Record<string, any>[]).map((x) => {
            const open = x.endedAt == null;
            return (
              <div className="Lookout-incident">
                <span className={'Lookout-dot Lookout-dot--' + (open ? 'down' : 'up')} />
                <span className="Lookout-incidentWhen">{new Date(x.startedAt * 1000).toLocaleString()}</span>
                <span className="Lookout-incidentWhat">{x.detail || x.error}</span>
                <span className="Lookout-incidentLen">
                  {open ? app.translator.trans('ernestdefoe-lookout.forum.monitor.ongoing') : ago(Date.now() / 1000 - (x.endedAt - x.startedAt))}
                </span>
                <span className="Lookout-help">
                  {x.confirmed
                    ? app.translator.trans('ernestdefoe-lookout.forum.monitor.confirmed')
                    : app.translator.trans('ernestdefoe-lookout.forum.monitor.one_location')}
                </span>
              </div>
            );
          })
        )}
      </div>
    );
  }

  heroHead(a: Record<string, any>) {
    const target = a.type === 'tcp' ? `${a.tcpHost}:${a.tcpPort}` : a.type === 'heartbeat' ? typeLabel('heartbeat') : a.url;
    return (
      <div className="Lookout-monitorHead">
        <span className="Lookout-tile Lookout-tile--big" style={{ background: tileColor(this.monitor?.id ?? 0) }}>
          {String(a.name).charAt(0).toUpperCase()}
        </span>
        <div className="Lookout-monitorTitle">
          <h1 className="Lookout-heroTitle">{a.name}</h1>
          <div className="Lookout-heroLead">
            {target} · {typeLabel(a.type)} · {Math.round(a.interval / 60)} min
          </div>
        </div>
        <div className="Lookout-heroActions">
          <Button className="Button Lookout-ghost" loading={this.busy} onclick={this.togglePause.bind(this)}>
            {a.paused
              ? app.translator.trans('ernestdefoe-lookout.forum.monitor.resume')
              : app.translator.trans('ernestdefoe-lookout.forum.monitor.pause')}
          </Button>
          {a.type === 'http' || a.type === 'flarum' ? (
            <Button
              className="Button Lookout-ghost"
              icon="fas fa-tower-broadcast"
              title={extractText(app.translator.trans('ernestdefoe-lookout.forum.add.community_help'))}
              onclick={this.toggleCommunity.bind(this)}
            >
              {a.community
                ? app.translator.trans('ernestdefoe-lookout.forum.monitor.community_on')
                : app.translator.trans('ernestdefoe-lookout.forum.monitor.community_off')}
            </Button>
          ) : null}
          <Button className="Button Lookout-ghost" onclick={this.remove.bind(this)}>
            {app.translator.trans('ernestdefoe-lookout.forum.monitor.delete')}
          </Button>
        </div>
      </div>
    );
  }
}
