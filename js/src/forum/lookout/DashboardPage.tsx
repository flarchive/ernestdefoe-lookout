import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import SignInPrompt from './SignInPrompt';
import { closedPage, notOpen, NotOpenPage } from './NotOpen';
import Unavailable from './Unavailable';
import Ring from './Ring';
import Bars from './Bars';
import { list, stateOf, tileColor, ago, type Row, typeLabel } from './api';

/** /lookout: a member's monitors (mockup A). */
export default class DashboardPage extends Page {
  monitors: Row[] | null = null;
  loadedAt = 0;
  timer?: number;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    if (closedPage()) return;
    app.history.push('lookout', extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.title')));
    app.setTitle(extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.title')));
    this.bodyClass = 'App--lookout';
    if (app.session.user) this.load();
    // refresh while the tab is visible; checks land every minute or more
    this.timer = window.setInterval(() => app.session.user && document.visibilityState === 'visible' && this.load(), 60000);
  }

  onremove(vnode: Mithril.VnodeDOM) {
    super.onremove(vnode);
    window.clearInterval(this.timer);
  }

  unavailable = false;

  async load() {
    try {
      this.monitors = await list('lookout-monitors', '?page[limit]=500');
      this.unavailable = false;
    } catch (e: any) {
      this.unavailable = e?.status === 503;
      if (!this.unavailable) throw e;
    }
    this.loadedAt = Date.now() / 1000;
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
    return (
      <PageStructure className="LookoutPage" hero={() => this.hero()} sidebar={() => <IndexSidebar />} loading={this.monitors === null}>
        {this.monitors === null ? <LoadingIndicator /> : this.content(this.monitors)}
      </PageStructure>
    );
  }

  counts() {
    const ms = this.monitors || [];
    const by = (k: string) => ms.filter((r) => stateOf(r.attributes).kind === k).length;
    const ups = ms.map((r) => r.attributes.uptime24h).filter((v) => typeof v === 'number') as number[];
    const lat = ms.map((r) => r.attributes.lastMs).filter((v) => typeof v === 'number') as number[];
    return {
      up: by('up'),
      down: by('down'),
      look: by('warn'),
      uptime: ups.length ? ups.reduce((a, b) => a + b, 0) / ups.length : null,
      ms: lat.length ? Math.round(lat.reduce((a, b) => a + b, 0) / lat.length) : null,
    };
  }

  hero() {
    const c = this.counts();
    const ok = c.down === 0 && c.look === 0;
    const max = app.forum.attribute<number>('lookoutMaxMonitors');
    const used = this.monitors?.length ?? 0;
    return (
      <header className="Lookout-hero">
        <div className="container Lookout-heroInner">
          <Ring
            pct={c.uptime}
            label={extractText(
              app.translator.trans('ernestdefoe-lookout.forum.dashboard.ring_label', { pct: c.uptime === null ? '—' : c.uptime.toFixed(2) + '%' })
            )}
          />
          <div className="Lookout-heroText">
            <div className={'Lookout-live' + (c.down ? ' Lookout-live--bad' : '')}>
              <span className="Lookout-pulse" aria-hidden="true" />
              {app.translator.trans('ernestdefoe-lookout.forum.dashboard.live', { time: ago(this.loadedAt) })}
            </div>
            <h1 className="Lookout-heroTitle">
              {ok
                ? app.translator.trans('ernestdefoe-lookout.forum.dashboard.all_good')
                : app.translator.trans('ernestdefoe-lookout.forum.dashboard.summary', { down: c.down, look: c.look })}
            </h1>
            <p className="Lookout-heroLead">{app.translator.trans('ernestdefoe-lookout.forum.dashboard.lead')}</p>
          </div>
          {used < max ? (
            <Link className="Button Lookout-heroButton" href={app.route('ernestdefoe-lookout.add')}>
              <Icon name="fas fa-plus" /> {app.translator.trans('ernestdefoe-lookout.forum.dashboard.add')}
            </Link>
          ) : null}
        </div>
      </header>
    );
  }

  content(ms: Row[]) {
    const c = this.counts();
    const max = app.forum.attribute<number>('lookoutMaxMonitors');
    const minutes = Math.round(app.forum.attribute<number>('lookoutMinInterval') / 60);

    return (
      <div className="Lookout-dash">
        {this.stats(c)}

        <div className="Lookout-sectionHead">
          <h2>{app.translator.trans('ernestdefoe-lookout.forum.dashboard.title')}</h2>
          <span>{app.translator.trans('ernestdefoe-lookout.forum.dashboard.plan', { used: ms.length, max, minutes })}</span>
        </div>

        {this.monitorList(ms, max)}

        <div className="Lookout-footerRow">
          <Link className="Button" href={app.route('ernestdefoe-lookout.settings')}>
            <Icon name="fas fa-bell" /> {app.translator.trans('ernestdefoe-lookout.forum.dashboard.settings')}
          </Link>
          <span>{app.translator.trans('ernestdefoe-lookout.forum.dashboard.alerts_only')}</span>
        </div>
      </div>
    );
  }

  card(r: Row) {
    const a = r.attributes;
    const s = stateOf(a);
    const meta =
      a.state === 'unverified'
        ? extractText(app.translator.trans('ernestdefoe-lookout.forum.state.unverified'))
        : a.lastMs != null
          ? a.lastMs + ' ms'
          : a.type === 'heartbeat'
            ? ago(a.lastCheckAt)
            : '—';
    return (
      <Link className={'Lookout-card Lookout-card--' + s.kind} href={app.route('ernestdefoe-lookout.monitor', { id: r.id })}>
        <div className="Lookout-cardHead">
          <span className="Lookout-tile" style={{ background: tileColor(r.id) }}>
            {String(a.name || '?')
              .charAt(0)
              .toUpperCase()}
          </span>
          <div className="Lookout-cardTitle">
            <div className="Lookout-cardName">{a.name}</div>
            <div className="Lookout-cardHost">
              {a.type === 'heartbeat' ? extractText(app.translator.trans('ernestdefoe-lookout.forum.types.heartbeat')) : a.host}
            </div>
          </div>
          <span className={'Lookout-pill Lookout-pill--' + s.kind}>
            <span className="Lookout-dot" />
            {s.label}
          </span>
        </div>
        <Bars bars={a.bars} label={a.uptime24h == null ? '' : a.uptime24h + '%'} />
        <div className="Lookout-cardFoot">
          <span>{typeLabel(a.type)}</span>
          <strong>{meta}</strong>
        </div>
      </Link>
    );
  }

  stat(label: string, value: Mithril.Children, icon: string, mod: string) {
    return (
      <div className={'Lookout-stat Lookout-stat--' + mod}>
        <span className="Lookout-statIcon">
          <Icon name={icon} />
        </span>
        <div>
          <div className="Lookout-statLabel">{label}</div>
          <div className="Lookout-statValue">{value}</div>
        </div>
      </div>
    );
  }

  stats(c: ReturnType<DashboardPage['counts']>) {
    return (
      <div className="Lookout-stats">
        {this.stat(extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.stat_up')), c.up, 'fas fa-check', 'up')}
        {this.stat(extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.stat_down')), c.down, 'fas fa-times', 'down')}
        {this.stat(extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.stat_look')), c.look, 'fas fa-exclamation-triangle', 'warn')}
        {this.stat(
          extractText(app.translator.trans('ernestdefoe-lookout.forum.dashboard.stat_ms')),
          c.ms === null ? '—' : c.ms + ' ms',
          'fas fa-wave-square',
          'info'
        )}
      </div>
    );
  }

  monitorList(ms: Row[], max: number) {
    return ms.length === 0 ? (
      <div className="Lookout-empty">
        <Icon name="fas fa-binoculars" />
        <h3>{app.translator.trans('ernestdefoe-lookout.forum.dashboard.empty_title')}</h3>
        <p>{app.translator.trans('ernestdefoe-lookout.forum.dashboard.empty_text')}</p>
        <Link className="Button Button--primary" href={app.route('ernestdefoe-lookout.add')}>
          {app.translator.trans('ernestdefoe-lookout.forum.dashboard.add')}
        </Link>
      </div>
    ) : (
      <div className="Lookout-grid">
        {ms.map((r) => this.card(r))}
        {ms.length < max ? (
          <Link className="Lookout-addCard" href={app.route('ernestdefoe-lookout.add')}>
            <span className="Lookout-addIcon">
              <Icon name="fas fa-plus" />
            </span>
            {app.translator.trans('ernestdefoe-lookout.forum.dashboard.add_another', { used: ms.length, max })}
          </Link>
        ) : null}
      </div>
    );
  }
}
