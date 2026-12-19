import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

export default [
  new Extend.Admin()
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout.open',
        type: 'boolean',
        label: app.translator.trans('ernestdefoe-lookout.admin.settings.open'),
        help: app.translator.trans('ernestdefoe-lookout.admin.settings.open_help'),
      }),
      100
    )
    .permission(
      () => ({
        permission: 'ernestdefoe-lookout.use',
        icon: 'fas fa-binoculars',
        label: app.translator.trans('ernestdefoe-lookout.admin.permissions.use'),
      }),
      'start',
      50
    )
    .permission(
      () => ({
        permission: 'ernestdefoe-lookout.staff',
        icon: 'fas fa-user-shield',
        label: app.translator.trans('ernestdefoe-lookout.admin.permissions.staff'),
      }),
      'moderate',
      10
    )
    .permission(
      () => ({
        permission: 'ernestdefoe-lookout.pro',
        icon: 'fas fa-star',
        label: app.translator.trans('ernestdefoe-lookout.admin.permissions.pro'),
      }),
      'start',
      49
    ),
];
