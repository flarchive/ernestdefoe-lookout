import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import PageStructure from 'flarum/forum/components/PageStructure';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import extractText from 'flarum/common/utils/extractText';
import Stream from 'flarum/common/utils/Stream';
import type Mithril from 'mithril';
import SignInPrompt from './SignInPrompt';
import { closedPage, notOpen, NotOpenPage } from './NotOpen';
import Unavailable from './Unavailable';
import RelaysPanel from './RelaysPanel';
import BadgeBuilder from './BadgeBuilder';
import DomainPanel from './DomainPanel';
import { api, list, type Row } from './api';

const err = (e: any) => e?.response?.errors?.[0]?.detail || extractText(app.translator.trans('core.lib.error.generic_message'));

/** /lookout/settings: Discord + webhook channels, and the member's status page. */
export default class SettingsPage extends Page {
  channels: Row[] | null = null;
  monitors: Row[] = [];
  page: Row | null = null;
  newType: 'discord' | 'webhook' | null = null;
  newUrl = Stream('');
  secret = '';
  error = '';
  slug = Stream('');
  title = Stream('');
  isPublic = false;
  showIcons = false;
  chosen: number[] = [];
  saved = false;
  saving = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    if (closedPage()) return;
    app.history.push('lookout-settings', extractText(app.translator.trans('ernestdefoe-lookout.forum.settings.title')));
    app.setTitle(extractText(app.translator.trans('ernestdefoe-lookout.forum.settings.title')));
    this.bodyClass = 'App--lookout';
    if (app.session.user) this.load();
  }

  unavailable = false;

  async load() {
    let channels: Row[], monitors: Row[], pages: Row[];
    try {
      [channels, monitors, pages] = await Promise.all([
        list('lookout-channels'),
        list('lookout-monitors', '?page[limit]=500'),
        list('lookout-status-pages'),
      ]);
    } catch (e: any) {
      this.unavailable = e?.status === 503;
      m.redraw();
      if (!this.unavailable) throw e;
      return;
    }
    this.channels = channels;
    this.monitors = monitors;
    this.page = pages[0] || null;
    if (this.page) {
      this.slug(this.page.attributes.slug);
      this.title(this.page.attributes.title);
      this.isPublic = this.page.attributes.isPublic;
      this.showIcons = !!this.page.attributes.showIcons;
      this.chosen = this.page.attributes.monitorIds;
    } else {
      this.slug(
        (app.session.user?.username() || '')
          .toLowerCase()
          .replace(/[^a-z0-9-]/g, '-')
          .slice(0, 40)
      );
      this.title(app.session.user?.displayName() || '');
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
    return (
      <PageStructure className="LookoutPage" hero={() => this.hero()} sidebar={() => <IndexSidebar />} loading={this.channels === null}>
        {this.channels === null ? <LoadingIndicator /> : this.content(this.channels)}
      </PageStructure>
    );
  }

  hero() {
    return (
      <header className="Lookout-hero Lookout-hero--short">
        <div className="container">
          <Link className="Lookout-back" href={app.route('ernestdefoe-lookout.dashboard')}>
            {app.translator.trans('ernestdefoe-lookout.forum.monitor.back')}
          </Link>
          <h1 className="Lookout-heroTitle">{app.translator.trans('ernestdefoe-lookout.forum.settings.title')}</h1>
        </div>
      </header>
    );
  }

  content(channels: Row[]) {
    return (
      <div className="Lookout-form">
        <div className="Lookout-panel">
          <h2>{app.translator.trans('ernestdefoe-lookout.forum.settings.channels')}</h2>
          <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.settings.channels_help')}</p>
          {channels.map((c) => this.channelRow(c))}
          {this.secret ? (
            <pre className="Lookout-pre">{app.translator.trans('ernestdefoe-lookout.forum.settings.secret_once', { secret: this.secret })}</pre>
          ) : null}
          {this.channelAdd()}
          {this.error ? <p className="Lookout-error">{this.error}</p> : null}
        </div>

        {this.statusPanel()}

        <RelaysPanel />
      </div>
    );
  }

  async addChannel(e: Event) {
    e.preventDefault();
    this.error = '';
    try {
      const res = await api<{ data: Row }>('POST', '/lookout-channels', { type: this.newType, url: this.newUrl() }, 'lookout-channels');
      this.channels = [...(this.channels || []), res.data];
      this.secret = res.data.attributes.signingSecret || '';
      this.newType = null;
      this.newUrl('');
    } catch (x) {
      this.error = err(x);
    }
    m.redraw();
  }

  async removeChannel(c: Row) {
    await api('DELETE', '/lookout-channels/' + c.id);
    this.channels = (this.channels || []).filter((x) => x.id !== c.id);
    m.redraw();
  }

  async savePage(e: Event) {
    e.preventDefault();
    this.saving = true;
    this.saved = false;
    this.error = '';
    const attrs = { slug: this.slug(), title: this.title(), isPublic: this.isPublic, showIcons: this.showIcons, monitorIds: this.chosen };
    try {
      const res = this.page
        ? await api<{ data: Row }>('PATCH', '/lookout-status-pages/' + this.page.id, attrs, 'lookout-status-pages', this.page.id)
        : await api<{ data: Row }>('POST', '/lookout-status-pages', attrs, 'lookout-status-pages');
      this.page = res.data;
      this.saved = true;
    } catch (x) {
      this.error = err(x);
    }
    this.saving = false;
    m.redraw();
  }

  channelRow(c: Row) {
    return (
      <div className="Lookout-channel">
        <span className={'Lookout-kindIcon Lookout-kindIcon--' + (c.attributes.type === 'discord' ? 'discord' : 'http')}>
          <Icon name={c.attributes.type === 'discord' ? 'fab fa-discord' : 'fas fa-link'} />
        </span>
        <div className="Lookout-channelText">
          <strong>{c.attributes.label}</strong>
          <span>{c.attributes.url}</span>
        </div>
        <Button className="Button Button--link" onclick={() => this.removeChannel(c)}>
          {app.translator.trans('ernestdefoe-lookout.forum.settings.remove')}
        </Button>
      </div>
    );
  }

  channelAdd() {
    return this.newType ? (
      <form className="Lookout-row" onsubmit={this.addChannel.bind(this)}>
        <label className="Lookout-field">
          <span>{app.translator.trans('ernestdefoe-lookout.forum.settings.url')}</span>
          <input className="FormControl" type="url" bidi={this.newUrl} required />
        </label>
        <Button type="submit" className="Button Button--primary">
          {app.translator.trans('ernestdefoe-lookout.forum.settings.add')}
        </Button>
      </form>
    ) : (
      <div className="Lookout-actions">
        <Button className="Button" icon="fab fa-discord" onclick={() => (this.newType = 'discord')}>
          {app.translator.trans('ernestdefoe-lookout.forum.settings.add_discord')}
        </Button>
        <Button className="Button" icon="fas fa-link" onclick={() => (this.newType = 'webhook')}>
          {app.translator.trans('ernestdefoe-lookout.forum.settings.add_webhook')}
        </Button>
      </div>
    );
  }

  statusPanel() {
    return (
      <form className="Lookout-panel" onsubmit={this.savePage.bind(this)}>
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.settings.status_page')}</h2>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.settings.status_help')}</p>
        <div className="Lookout-row">
          <label className="Lookout-field">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.settings.page_title')}</span>
            <input className="FormControl" bidi={this.title} required maxlength={80} />
          </label>
          <label className="Lookout-field">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.settings.slug')}</span>
            <div className="Lookout-slug">
              <span>{app.forum.attribute<string>('lookoutStatusUrl').replace(/^https?:\/\//, '')}/</span>
              <input className="FormControl" bidi={this.slug} required pattern="[a-z0-9][a-z0-9-]{1,38}[a-z0-9]" maxlength={40} />
            </div>
          </label>
        </div>
        {this.monitorChecks()}
        <label className="Lookout-check">
          <input type="checkbox" checked={this.isPublic} onchange={(e: Event) => (this.isPublic = (e.target as HTMLInputElement).checked)} />
          {app.translator.trans('ernestdefoe-lookout.forum.settings.public')}
        </label>
        <label className="Lookout-check">
          <input type="checkbox" checked={this.showIcons} onchange={(e: Event) => (this.showIcons = (e.target as HTMLInputElement).checked)} />
          {app.translator.trans('ernestdefoe-lookout.forum.settings.show_icons')}
        </label>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.settings.show_icons_help')}</p>
        <div className="Lookout-actions">
          <Button type="submit" className="Button Button--primary" loading={this.saving}>
            {app.translator.trans('ernestdefoe-lookout.forum.settings.save')}
          </Button>
          {this.page?.attributes.isPublic ? (
            <a className="Button" href={this.page.attributes.url} target="_blank" rel="noopener">
              {this.page.attributes.url.replace(/^https?:\/\//, '')} <Icon name="fas fa-external-link-alt" />
            </a>
          ) : null}
          {this.saved ? <span className="Lookout-ok">{app.translator.trans('ernestdefoe-lookout.forum.settings.saved')}</span> : null}
        </div>
        {this.page?.attributes.isPublic ? <BadgeBuilder url={this.page.attributes.url} /> : null}
        {this.page ? (
          <DomainPanel
            page={this.page}
            onsaved={(row: Row) => {
              this.page = row;
            }}
          />
        ) : null}
      </form>
    );
  }

  monitorChecks() {
    return (
      <div className="Lookout-field">
        <span>{app.translator.trans('ernestdefoe-lookout.forum.settings.monitors_on_page')}</span>
        <div className="Lookout-checks">
          {this.monitors.map((r) => (
            <label className="Lookout-check">
              <input
                type="checkbox"
                checked={this.chosen.includes(Number(r.id))}
                onchange={(e: Event) => {
                  const id = Number(r.id);
                  this.chosen = (e.target as HTMLInputElement).checked ? [...this.chosen, id] : this.chosen.filter((x) => x !== id);
                }}
              />
              {r.attributes.name}
            </label>
          ))}
        </div>
      </div>
    );
  }
}
