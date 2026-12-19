import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';

/** Lookout's database is unreachable (the API answered 503): the forum works, Lookout's pages wait. */
export default class Unavailable extends Component {
  view() {
    return (
      <div className="Lookout-empty">
        <Icon name="fas fa-tools" />
        <h3>{app.translator.trans('ernestdefoe-lookout.forum.unavailable.title')}</h3>
        <p>{app.translator.trans('ernestdefoe-lookout.forum.unavailable.text')}</p>
      </div>
    );
  }
}
