import Component, { type ComponentAttrs } from 'flarum/common/Component';

/** 24 hourly cells: u up, w some failures, d down, n no data. */
export default class Bars extends Component<ComponentAttrs & { bars: string[]; label?: string }> {
  view() {
    return (
      <div className="Lookout-bars" role="img" aria-label={this.attrs.label}>
        {(this.attrs.bars || []).map((b) => (
          <span className={'Lookout-bar Lookout-bar--' + b} />
        ))}
      </div>
    );
  }
}
