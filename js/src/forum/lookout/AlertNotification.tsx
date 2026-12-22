import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';

/** A Lookout alert in the notifications list: "My forum is down", linking to the monitor. */
export default class AlertNotification extends Notification {
  data(): Record<string, any> {
    return (this.attrs.notification.content() as Record<string, any>) || {};
  }

  icon() {
    const e = this.data().event;
    return e === 'recovered' || e === 'unblocked' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle';
  }

  href() {
    return app.route('ernestdefoe-lookout.monitor', { id: this.data().monitorId });
  }

  content() {
    const d = this.data();
    const p = { name: d.name || '' };
    const keys: Record<string, string> = {
      down: 'ernestdefoe-lookout.forum.notifications.down',
      down_one_location: 'ernestdefoe-lookout.forum.notifications.down_one_location',
      recovered: 'ernestdefoe-lookout.forum.notifications.recovered',
      degraded: 'ernestdefoe-lookout.forum.notifications.degraded',
      blocked: 'ernestdefoe-lookout.forum.notifications.blocked',
      unblocked: 'ernestdefoe-lookout.forum.notifications.unblocked',
      heartbeat_missed: 'ernestdefoe-lookout.forum.notifications.heartbeat_missed',
      ssl_expiring: 'ernestdefoe-lookout.forum.notifications.ssl_expiring',
    };
    return app.translator.trans(keys[d.event] || keys.down, p);
  }

  excerpt() {
    return this.data().detail || null;
  }
}
