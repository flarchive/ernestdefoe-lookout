import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import LinkButton from 'flarum/common/components/LinkButton';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-lookout', () => {
  // "Lookout" in the sidebar for members who may use it (guests see a sign-up prompt on the page itself).
  extend('flarum/forum/components/IndexSidebar', 'navItems', function (items: ItemList<Mithril.Children>) {
    // members who may use it, and guests (the page invites them to sign up); before Lookout is
    // open to members, only those with the permission (staff) see it at all
    const canUse = app.forum.attribute('lookoutCanUse');
    if (!canUse && (app.session.user || !app.forum.attribute('lookoutOpen'))) return;
    items.add(
      'ernestdefoe-lookout',
      <LinkButton href={app.route('ernestdefoe-lookout.dashboard')} icon="fas fa-binoculars">
        {app.translator.trans('ernestdefoe-lookout.forum.nav.lookout')}
      </LinkButton>,
      84
    );
  });

  extend(
    'flarum/forum/components/NotificationGrid',
    'notificationTypes',
    function (items: ItemList<{ name: string; icon: string; label: Mithril.Children }>) {
      items.add('lookoutAlert', {
        name: 'lookoutAlert',
        icon: 'fas fa-binoculars',
        label: app.translator.trans('ernestdefoe-lookout.forum.notifications.alert_preference'),
      });
    }
  );
});
