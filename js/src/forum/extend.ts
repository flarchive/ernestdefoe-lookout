import Extend from 'flarum/common/extenders';
import AlertNotification from './lookout/AlertNotification';

/* The member pages are lazy chunks, fetched only when a Lookout page is opened. */
export default [
  new Extend.Routes()
    .add('ernestdefoe-lookout.dashboard', '/lookout', () => import('./lookout/DashboardPage'))
    .add('ernestdefoe-lookout.add', '/lookout/add', () => import('./lookout/AddPage'))
    .add('ernestdefoe-lookout.monitor', '/lookout/m/:id', () => import('./lookout/MonitorPage'))
    .add('ernestdefoe-lookout.settings', '/lookout/settings', () => import('./lookout/SettingsPage')),
  new Extend.Notification().add('lookoutAlert', AlertNotification),
];
