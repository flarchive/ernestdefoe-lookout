import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import extractText from 'flarum/common/utils/extractText';
import Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';
import SignInPrompt from './SignInPrompt';
import { closedPage, notOpen, NotOpenPage } from './NotOpen';
import { api, list, guessDomain, hostOf, type Row, typeLabel, METHOD_LABEL } from './api';

type Kind = 'flarum' | 'http' | 'tcp' | 'heartbeat';
const KINDS: { id: Kind; icon: string; help: () => Mithril.Children }[] = [
  { id: 'flarum', icon: 'fas fa-comments', help: () => app.translator.trans('ernestdefoe-lookout.forum.add.kind_flarum') },
  { id: 'http', icon: 'fas fa-globe', help: () => app.translator.trans('ernestdefoe-lookout.forum.add.kind_http') },
  { id: 'heartbeat', icon: 'fas fa-heartbeat', help: () => app.translator.trans('ernestdefoe-lookout.forum.add.kind_heartbeat') },
  { id: 'tcp', icon: 'fas fa-plug', help: () => app.translator.trans('ernestdefoe-lookout.forum.add.kind_tcp') },
];

/** /lookout/add: what to watch, prove it's yours, start (mockup B). */
export default class AddPage extends Page {
  kind: Kind = 'flarum';
  name = Stream('');
  url = Stream('https://');
  keyword = Stream('');
  tcpHost = Stream('');
  tcpPort = Stream('443');
  interval = Stream(String(app.forum.attribute<number>('lookoutMinInterval') / 60));
  community = true;
  saving = false;
  error = '';
  created: Row | null = null;
  domain: Row | null = null;
  method: 'dns' | 'file' | 'meta' = 'dns';
  poll?: number;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    if (closedPage()) return;
    app.history.push('lookout-add', extractText(app.translator.trans('ernestdefoe-lookout.forum.add.title')));
    app.setTitle(extractText(app.translator.trans('ernestdefoe-lookout.forum.add.title')));
    this.bodyClass = 'App--lookout';
  }

  onremove(vnode: Mithril.VnodeDOM) {
    super.onremove(vnode);
    window.clearInterval(this.poll);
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
    return (
      <PageStructure className="LookoutPage" hero={() => this.hero()} sidebar={() => <IndexSidebar />}>
        <div className="Lookout-form">{this.created ? this.verifyStep() : this.whatStep()}</div>
      </PageStructure>
    );
  }

  hero() {
    const step = (n: number, label: Mithril.Children, state: 'on' | 'done' | 'off') => (
      <span className={'Lookout-step Lookout-step--' + state}>
        <span className="Lookout-stepNum">{state === 'done' ? <Icon name="fas fa-check" /> : n}</span>
        {label}
      </span>
    );
    const verified = this.created?.attributes.verified;
    return (
      <header className="Lookout-hero Lookout-hero--short">
        <div className="container">
          <Link className="Lookout-back" href={app.route('ernestdefoe-lookout.dashboard')}>
            {app.translator.trans('ernestdefoe-lookout.forum.add.back')}
          </Link>
          <h1 className="Lookout-heroTitle">{app.translator.trans('ernestdefoe-lookout.forum.add.title')}</h1>
          <div className="Lookout-steps">
            {step(1, app.translator.trans('ernestdefoe-lookout.forum.add.step1'), this.created ? 'done' : 'on')}
            {step(2, app.translator.trans('ernestdefoe-lookout.forum.add.step2'), verified ? 'done' : this.created ? 'on' : 'off')}
            {step(3, app.translator.trans('ernestdefoe-lookout.forum.add.step3'), verified ? 'on' : 'off')}
          </div>
        </div>
      </header>
    );
  }

  whatStep() {
    return (
      <form className="Lookout-panel" onsubmit={this.save.bind(this)}>
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.add.step1')}</h2>
        {this.kindPicker()}

        <label className="Lookout-field">
          <span>{app.translator.trans('ernestdefoe-lookout.forum.add.name')}</span>
          <input
            className="FormControl"
            bidi={this.name}
            placeholder={extractText(app.translator.trans('ernestdefoe-lookout.forum.add.name_placeholder'))}
            maxlength={100}
            required
          />
        </label>

        {this.targetFields()}

        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.add.free_extras')}</p>
        {this.error ? <p className="Lookout-error">{this.error}</p> : null}
        <div className="Lookout-actions">
          <Button type="submit" className="Button Button--primary Lookout-go" loading={this.saving}>
            {app.translator.trans('ernestdefoe-lookout.forum.add.start')} <Icon name="fas fa-arrow-right" />
          </Button>
        </div>
      </form>
    );
  }

  async save(e: Event) {
    e.preventDefault();
    this.saving = true;
    this.error = '';
    const attrs: Record<string, unknown> = { type: this.kind, name: this.name(), interval: Math.max(1, Number(this.interval()) || 5) * 60 };
    if (this.kind === 'flarum' || this.kind === 'http') Object.assign(attrs, { url: this.url(), community: this.community });
    if (this.kind === 'http' && this.keyword()) attrs.keyword = this.keyword();
    if (this.kind === 'tcp') Object.assign(attrs, { tcpHost: this.tcpHost(), tcpPort: Number(this.tcpPort()) });
    try {
      const res = await api<{ data: Row }>('POST', '/lookout-monitors', attrs, 'lookout-monitors');
      this.created = res.data;
      if (!res.data.attributes.verified) await this.ensureDomain(res.data.attributes.host);
    } catch (err: any) {
      this.error = err?.response?.errors?.[0]?.detail || extractText(app.translator.trans('core.lib.error.generic_message'));
    }
    this.saving = false;
    m.redraw();
  }

  /** Reuse a domain the member already added for this host, or start a new one. */
  async ensureDomain(host: string) {
    const domains = await list('lookout-domains');
    this.domain = domains.find((d) => host === d.attributes.domain || host.endsWith('.' + d.attributes.domain)) || null;
    if (!this.domain) {
      const res = await api<{ data: Row }>(
        'POST',
        '/lookout-domains',
        { domain: guessDomain(host || hostOf(this.url())), method: this.method },
        'lookout-domains'
      );
      this.domain = res.data;
    }
    this.method = this.domain.attributes.method;
  }

  verifyStep() {
    const a = this.created!.attributes;
    if (a.verified || a.type === 'heartbeat' || a.staff) return this.doneStep();
    const d = this.domain?.attributes;
    if (!d) return <div className="Lookout-panel">…</div>;
    const instructions = {
      dns: {
        title: app.translator.trans('ernestdefoe-lookout.forum.add.dns_title'),
        text: app.translator.trans('ernestdefoe-lookout.forum.add.dns_text'),
        code: `_lookout.${d.domain}   TXT   "lookout-verify=${d.token}"`,
      },
      file: {
        title: app.translator.trans('ernestdefoe-lookout.forum.add.file_title'),
        text: app.translator.trans('ernestdefoe-lookout.forum.add.file_text'),
        code: `https://${d.domain}/.well-known/lookout-verify.txt\n→ ${d.token}`,
      },
      meta: {
        title: app.translator.trans('ernestdefoe-lookout.forum.add.meta_title'),
        text: app.translator.trans('ernestdefoe-lookout.forum.add.meta_text'),
        code: `<meta name="lookout-verify" content="${d.token}">`,
      },
    }[this.method];
    const checking = d.status === 'pending' && !!this.poll;
    return (
      <div className="Lookout-panel">
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.add.step2')}</h2>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.add.verify_lead')}</p>
        {this.methodPanel(instructions)}
        {d.status === 'failed' && d.detail ? <p className="Lookout-error">{d.detail}</p> : null}
        <div className="Lookout-actions">
          <Button className="Button Button--primary" loading={checking} onclick={this.check.bind(this)}>
            {checking
              ? app.translator.trans('ernestdefoe-lookout.forum.add.checking')
              : app.translator.trans('ernestdefoe-lookout.forum.add.check_now')}
          </Button>
          <Link className="Button" href={app.route('ernestdefoe-lookout.dashboard')}>
            {app.translator.trans('ernestdefoe-lookout.forum.add.back')}
          </Link>
        </div>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.monitor.waiting_verify')}</p>
      </div>
    );
  }

  async check() {
    if (!this.domain) return;
    try {
      const res = await api<{ data: Row }>(
        'PATCH',
        '/lookout-domains/' + this.domain.id,
        { method: this.method, check: true },
        'lookout-domains',
        this.domain.id
      );
      this.domain = res.data;
    } catch {
      return; // e.g. "we just checked": core already shows the message
    }
    window.clearInterval(this.poll);
    let tries = 0;
    // the checker tries within a few seconds; ask for the answer every 4 s for up to 2 minutes
    this.poll = window.setInterval(async () => {
      tries++;
      const d = await api<{ data: Row }>('GET', '/lookout-domains/' + this.domain!.id);
      this.domain = d.data;
      if (d.data.attributes.status !== 'pending' || tries > 30) {
        window.clearInterval(this.poll);
        this.poll = undefined;
        if (d.data.attributes.status === 'verified') {
          const mres = await api<{ data: Row }>('GET', '/lookout-monitors/' + this.created!.id);
          this.created = mres.data;
        }
      }
      m.redraw();
    }, 4000);
    m.redraw();
  }

  doneStep() {
    const a = this.created!.attributes;
    const why = a.staff
      ? app.translator.trans('ernestdefoe-lookout.forum.add.staff_ok')
      : a.type === 'heartbeat'
        ? app.translator.trans('ernestdefoe-lookout.forum.add.heartbeat_ok')
        : app.translator.trans('ernestdefoe-lookout.forum.add.verified', { domain: this.domain?.attributes.domain || a.host });
    return (
      <div className="Lookout-panel">
        <p className="Lookout-ok">
          <Icon name="fas fa-check" /> {why}
        </p>
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.add.step3')}</h2>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.add.alerts_text')}</p>
        <div className="Lookout-actions">
          <Link className="Button Button--primary Lookout-go" href={app.route('ernestdefoe-lookout.monitor', { id: this.created!.id })}>
            {app.translator.trans('ernestdefoe-lookout.forum.add.start')} <Icon name="fas fa-arrow-right" />
          </Link>
          <Link className="Button" href={app.route('ernestdefoe-lookout.settings')}>
            {app.translator.trans('ernestdefoe-lookout.forum.dashboard.settings')}
          </Link>
        </div>
      </div>
    );
  }

  kindPicker() {
    return (
      <div className="Lookout-kinds" role="radiogroup">
        {KINDS.map((k) => (
          <button
            type="button"
            role="radio"
            aria-checked={this.kind === k.id ? 'true' : 'false'}
            className={'Lookout-kind' + (this.kind === k.id ? ' is-on' : '')}
            onclick={() => (this.kind = k.id)}
          >
            <span className={'Lookout-kindIcon Lookout-kindIcon--' + k.id}>
              <Icon name={k.icon} />
            </span>
            <span className="Lookout-kindText">
              <strong>{typeLabel(k.id)}</strong>
              <span>{k.help()}</span>
            </span>
          </button>
        ))}
      </div>
    );
  }

  targetFields() {
    const staff = app.forum.attribute<boolean>('lookoutStaff');
    return (
      <div className="Lookout-targetFields">
        {this.kind === 'flarum' || this.kind === 'http' ? (
          <label className="Lookout-field">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.add.address')}</span>
            <input className="FormControl" type="url" bidi={this.url} required maxlength={2000} />
          </label>
        ) : null}
        {this.kind === 'http' ? (
          <label className="Lookout-field">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.add.keyword')}</span>
            <input className="FormControl" bidi={this.keyword} maxlength={200} />
          </label>
        ) : null}
        {this.kind === 'tcp' ? (
          <div className="Lookout-row">
            <label className="Lookout-field">
              <span>{app.translator.trans('ernestdefoe-lookout.forum.add.host')}</span>
              <input className="FormControl" bidi={this.tcpHost} required />
            </label>
            <label className="Lookout-field Lookout-field--small">
              <span>{app.translator.trans('ernestdefoe-lookout.forum.add.port')}</span>
              <input className="FormControl" type="number" bidi={this.tcpPort} required />
            </label>
          </div>
        ) : null}
        {this.kind === 'heartbeat' ? (
          <label className="Lookout-field Lookout-field--small">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.add.every_heartbeat')}</span>
            <input className="FormControl" type="number" min={1} bidi={this.interval} />
          </label>
        ) : staff ? (
          <label className="Lookout-field Lookout-field--small">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.add.every')}</span>
            <input className="FormControl" type="number" min={1} bidi={this.interval} />
          </label>
        ) : null}
        {this.kind === 'flarum' || this.kind === 'http' ? (
          <label className="Lookout-check">
            <input type="checkbox" checked={this.community} onchange={(e: Event) => (this.community = (e.target as HTMLInputElement).checked)} />{' '}
            <span>
              <strong>{app.translator.trans('ernestdefoe-lookout.forum.add.community')}</strong>
              <br />
              <span className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.add.community_help')}</span>
            </span>
          </label>
        ) : null}
      </div>
    );
  }

  methodPanel(instructions: { title: Mithril.Children; text: Mithril.Children; code: string }) {
    return (
      <div>
        <div className="Lookout-tabs" role="tablist">
          {(['dns', 'file', 'meta'] as const).map((id) => (
            <button
              type="button"
              role="tab"
              aria-selected={this.method === id ? 'true' : 'false'}
              className={'Lookout-tab' + (this.method === id ? ' is-on' : '')}
              onclick={() => (this.method = id)}
            >
              {METHOD_LABEL[id]()}
            </button>
          ))}
        </div>
        <div className="Lookout-code">
          <strong>{instructions.title}</strong>
          <p>{instructions.text}</p>
          <pre>{instructions.code}</pre>
        </div>
      </div>
    );
  }
}
