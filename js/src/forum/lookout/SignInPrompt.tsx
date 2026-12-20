import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';

/** Guests see what Lookout is and how to start: an ernestdefoe.online account. */
export default class SignInPrompt extends Component {
  view() {
    return (
      <div className="Lookout-empty">
        <Icon name="fas fa-binoculars" />
        <h3>{app.translator.trans('ernestdefoe-lookout.forum.guest.title')}</h3>
        <p>{app.translator.trans('ernestdefoe-lookout.forum.guest.text')}</p>
        <div className="Lookout-actions Lookout-actions--center">
          <Button className="Button Button--primary" onclick={() => app.modal.show(() => import('flarum/forum/components/SignUpModal'))}>
            {app.translator.trans('ernestdefoe-lookout.forum.guest.sign_up')}
          </Button>
          <Button className="Button" onclick={() => app.modal.show(() => import('flarum/forum/components/LogInModal'))}>
            {app.translator.trans('ernestdefoe-lookout.forum.guest.log_in')}
          </Button>
        </div>
      </div>
    );
  }
}
