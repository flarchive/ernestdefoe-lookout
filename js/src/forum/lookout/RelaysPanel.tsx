import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import extractText from 'flarum/common/utils/extractText';
import Stream from 'flarum/common/utils/Stream';
import { api, list, type Row } from './api';

// literal keys: the locale check reads them
const STATUS: Record<string, () => any> = {
  pending: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.pending'),
  active: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.active'),
  failing: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.failing'),
  dropped: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.dropped'),
  off: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.off'),
  revoked: () => app.translator.trans('ernestdefoe-lookout.forum.relays.status.revoked'),
};
const err = (e: any) => e?.response?.errors?.[0]?.detail || extractText(app.translator.trans('core.lib.error.generic_message'));

/**
 * Community checks: forums the member offers to help confirm outages (ernestdefoe/lookout-relay).
 * Loads its own list; the relay key is shown once, right after adding.
 */
export default class RelaysPanel extends Component {
  relays: Row[] | null = null;
  url = Stream('');
  key = '';
  error = '';
  adding = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    list('lookout-relays').then((rows) => {
      this.relays = rows;
      m.redraw();
    });
  }

  view() {
    return (
      <div className="Lookout-panel">
        <h2>{app.translator.trans('ernestdefoe-lookout.forum.relays.title')}</h2>
        <p className="Lookout-help">{app.translator.trans('ernestdefoe-lookout.forum.relays.help')}</p>
        {(this.relays || []).map((r) => this.row(r))}
        {this.key ? <pre className="Lookout-pre">{app.translator.trans('ernestdefoe-lookout.forum.relays.key_once', { key: this.key })}</pre> : null}
        <form className="Lookout-row" onsubmit={this.add.bind(this)}>
          <label className="Lookout-field">
            <span>{app.translator.trans('ernestdefoe-lookout.forum.relays.url')}</span>
            <input className="FormControl" type="url" placeholder="https://forum.example.com" bidi={this.url} required />
          </label>
          <Button type="submit" className="Button Button--primary" loading={this.adding}>
            {app.translator.trans('ernestdefoe-lookout.forum.relays.add')}
          </Button>
        </form>
        {this.error ? <p className="Lookout-error">{this.error}</p> : null}
      </div>
    );
  }

  row(r: Row) {
    const a = r.attributes;
    const where = a.country ? ' · ' + a.country : '';
    return (
      <div className="Lookout-channel">
        <span className="Lookout-kindIcon Lookout-kindIcon--http">
          <Icon name="fas fa-tower-broadcast" />
        </span>
        <div className="Lookout-channelText">
          <strong>{a.url}</strong>
          <span>
            {(STATUS[a.status] || STATUS.pending)()}
            {where}
            {a.status === 'failing' && a.lastError ? ' · ' + a.lastError : ''}
            {a.test ? ' · ' + extractText(app.translator.trans('ernestdefoe-lookout.forum.relays.test')) : ''}
          </span>
        </div>
        {a.mine && a.status !== 'revoked' ? (
          <Button className="Button Button--link" onclick={() => this.toggle(r)}>
            {a.status === 'off'
              ? app.translator.trans('ernestdefoe-lookout.forum.relays.turn_on')
              : app.translator.trans('ernestdefoe-lookout.forum.relays.turn_off')}
          </Button>
        ) : null}
        {a.mine && a.status !== 'revoked' ? (
          <Button className="Button Button--link" onclick={() => this.save(r, { rotate: true })}>
            {app.translator.trans('ernestdefoe-lookout.forum.relays.new_key')}
          </Button>
        ) : null}
        {!a.mine && a.status !== 'revoked' ? (
          <Button className="Button Button--link" onclick={() => this.save(r, { status: 'revoked' })}>
            {app.translator.trans('ernestdefoe-lookout.forum.relays.revoke')}
          </Button>
        ) : null}
        {a.mine ? (
          <Button className="Button Button--link" onclick={() => this.remove(r)}>
            {app.translator.trans('ernestdefoe-lookout.forum.settings.remove')}
          </Button>
        ) : null}
      </div>
    );
  }

  async add(e: Event) {
    e.preventDefault();
    this.error = '';
    this.adding = true;
    try {
      const res = await api<{ data: Row }>('POST', '/lookout-relays', { url: this.url() }, 'lookout-relays');
      this.relays = [...(this.relays || []), res.data];
      this.key = res.data.attributes.relayKey || '';
      this.url('');
    } catch (x) {
      this.error = err(x);
    }
    this.adding = false;
    m.redraw();
  }

  toggle(r: Row) {
    return this.save(r, { status: r.attributes.status === 'off' ? 'pending' : 'off' });
  }

  /** PATCH one relay; a new key (after "New key") is shown once, like on adding. */
  async save(r: Row, attrs: Record<string, unknown>) {
    this.error = '';
    try {
      const res = await api<{ data: Row }>('PATCH', '/lookout-relays/' + r.id, attrs, 'lookout-relays', r.id);
      this.relays = (this.relays || []).map((x) => (x.id === r.id ? res.data : x));
      if (res.data.attributes.relayKey) this.key = res.data.attributes.relayKey;
    } catch (x) {
      this.error = err(x);
    }
    m.redraw();
  }

  async remove(r: Row) {
    await api('DELETE', '/lookout-relays/' + r.id);
    this.relays = (this.relays || []).filter((x) => x.id !== r.id);
    m.redraw();
  }
}
