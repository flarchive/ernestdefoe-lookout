import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';
import { api, type Row } from './api';

// full keys, so the CI locale check can see them
const STATES: Record<string, string> = {
  waiting_dns: 'ernestdefoe-lookout.forum.settings.domain.state_waiting_dns',
  issuing: 'ernestdefoe-lookout.forum.settings.domain.state_issuing',
  live: 'ernestdefoe-lookout.forum.settings.domain.state_live',
  failed: 'ernestdefoe-lookout.forum.settings.domain.state_failed',
  lapsed: 'ernestdefoe-lookout.forum.settings.domain.state_lapsed',
  expired: 'ernestdefoe-lookout.forum.settings.domain.state_expired',
  detached: 'ernestdefoe-lookout.forum.settings.domain.state_detached',
};
const DETAILS: Record<string, string> = {
  dns_missing: 'ernestdefoe-lookout.forum.settings.domain.detail_dns_missing',
  dns_elsewhere: 'ernestdefoe-lookout.forum.settings.domain.detail_dns_elsewhere',
  dns_proxied: 'ernestdefoe-lookout.forum.settings.domain.detail_dns_proxied',
  caa: 'ernestdefoe-lookout.forum.settings.domain.detail_caa',
  acme_failed: 'ernestdefoe-lookout.forum.settings.domain.detail_acme_failed',
  acme_rate_limited: 'ernestdefoe-lookout.forum.settings.domain.detail_acme_rate_limited',
  nginx_failed: 'ernestdefoe-lookout.forum.settings.domain.detail_nginx_failed',
  gone: 'ernestdefoe-lookout.forum.settings.domain.detail_gone',
  host_in_use: 'ernestdefoe-lookout.forum.settings.domain.detail_host_in_use',
};
const KIND: Record<string, string> = {
  live: 'up',
  lapsed: 'warn',
  waiting_dns: 'warn',
  issuing: 'warn',
  failed: 'down',
  expired: 'muted',
  detached: 'muted',
};
const BUSY = ['waiting_dns', 'issuing'];
const RETRY = ['failed', 'detached', 'expired'];

interface Attrs extends ComponentAttrs {
  page: Row;
  onsaved: (row: Row) => void;
}

/**
 * A status page's own address (Lookout Pro): the CNAME to add, the state the box reports, Try again
 * and Remove. While the box is working on it, the page row is read again every 30 s (not while the
 * tab is hidden).
 */
export default class DomainPanel extends Component<Attrs> {
  host = '';
  saving = false;
  error = '';
  timer: number | null = null;

  pageId = '';

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    this.pageId = this.attrs.page.id;
    this.host = this.attrs.page.attributes.customDomain || '';
    this.timer = window.setInterval(() => this.refresh(), 30000);
  }

  onbeforeupdate(vnode: Mithril.VnodeDOM<Attrs, this>) {
    super.onbeforeupdate(vnode);
    // another page (no key on this component: its siblings have none)
    if (this.attrs.page.id !== this.pageId) {
      this.pageId = this.attrs.page.id;
      this.host = this.attrs.page.attributes.customDomain || '';
      this.error = '';
    }
  }

  onremove() {
    if (this.timer !== null) window.clearInterval(this.timer);
  }

  async refresh() {
    const a = this.attrs.page.attributes;
    if (document.hidden || !BUSY.includes(a.customDomainState)) return;
    try {
      const res = await api<{ data: Row }>('GET', '/lookout-status-pages/' + this.attrs.page.id);
      this.attrs.onsaved(res.data);
      m.redraw();
    } catch {
      // a failed refresh changes nothing: the next one tries again
    }
  }

  async save(host: string) {
    this.saving = true;
    this.error = '';
    try {
      const res = await api<{ data: Row }>(
        'PATCH',
        '/lookout-status-pages/' + this.attrs.page.id,
        { customDomain: host },
        'lookout-status-pages',
        this.attrs.page.id
      );
      this.host = res.data.attributes.customDomain || '';
      this.attrs.onsaved(res.data);
    } catch (e: any) {
      this.error = e?.response?.errors?.[0]?.detail || extractText(app.translator.trans('core.lib.error.generic_message'));
    }
    this.saving = false;
    m.redraw();
  }

  view(): Mithril.Children {
    const t = (k: string, p: Record<string, string> = {}) => app.translator.trans(k, p);
    const a = this.attrs.page.attributes;
    const target = app.forum.attribute<string>('lookoutStatusUrl').replace(/^https?:\/\//, '');

    if (!app.forum.attribute<boolean>('lookoutPro')) {
      return (
        <div className="Lookout-domain">
          <h3>{t('ernestdefoe-lookout.forum.settings.domain.title')}</h3>
          <p className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.domain.pro_only')}</p>
        </div>
      );
    }

    const state: string | null = a.customDomainState || null;
    const shown = this.host.trim() || 'status.myforum.com';

    return (
      <div className="Lookout-domain">
        <h3>{t('ernestdefoe-lookout.forum.settings.domain.title')}</h3>
        <div className="Lookout-row">
          <label className="Lookout-field">
            <span>{t('ernestdefoe-lookout.forum.settings.domain.label')}</span>
            <input
              className="FormControl"
              value={this.host}
              maxlength={253}
              placeholder={extractText(t('ernestdefoe-lookout.forum.settings.domain.placeholder'))}
              autocapitalize="off"
              spellcheck={false}
              oninput={(e: Event) => (this.host = (e.target as HTMLInputElement).value)}
            />
          </label>
        </div>
        <p className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.domain.help')}</p>
        <code className="Lookout-domainRecord">{t('ernestdefoe-lookout.forum.settings.domain.record', { host: shown, target })}</code>
        <p className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.domain.proxy_note')}</p>
        {state ? (
          <p className={'Lookout-domainState Lookout-domainState--' + (KIND[state] || 'muted')}>
            {t(STATES[state] || STATES.failed, { host: a.customDomain })}
            {a.customDomainDetail && DETAILS[a.customDomainDetail] && state !== 'live' ? (
              <span className="Lookout-help"> {t(DETAILS[a.customDomainDetail], { target })}</span>
            ) : null}
          </p>
        ) : null}
        {this.error ? <p className="Lookout-error">{this.error}</p> : null}
        <div className="Lookout-actions">
          <Button
            className="Button Button--primary"
            loading={this.saving}
            disabled={this.host.trim() === '' || this.host.trim() === (a.customDomain || '')}
            onclick={() => this.save(this.host)}
          >
            {app.translator.trans('ernestdefoe-lookout.forum.settings.save')}
          </Button>
          {state && RETRY.includes(state) ? (
            <Button className="Button" loading={this.saving} onclick={() => this.save(a.customDomain)}>
              {t('ernestdefoe-lookout.forum.settings.domain.retry')}
            </Button>
          ) : null}
          {a.customDomain ? (
            <Button className="Button" loading={this.saving} onclick={() => this.save('')}>
              {t('ernestdefoe-lookout.forum.settings.domain.remove')}
            </Button>
          ) : null}
        </div>
        <p className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.domain.ct_note')}</p>
      </div>
    );
  }
}
