import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import type Mithril from 'mithril';

// full keys, so the CI locale check can see them
const STYLES: Record<string, string> = {
  flat: 'ernestdefoe-lookout.forum.settings.badge.style_flat',
  rounded: 'ernestdefoe-lookout.forum.settings.badge.style_rounded',
  square: 'ernestdefoe-lookout.forum.settings.badge.style_square',
};
const THEMES: Record<string, string> = {
  default: 'ernestdefoe-lookout.forum.settings.badge.theme_default',
  dark: 'ernestdefoe-lookout.forum.settings.badge.theme_dark',
  light: 'ernestdefoe-lookout.forum.settings.badge.theme_light',
  mono: 'ernestdefoe-lookout.forum.settings.badge.theme_mono',
  blue: 'ernestdefoe-lookout.forum.settings.badge.theme_blue',
};
const COPY: Record<string, string> = {
  link: 'ernestdefoe-lookout.forum.settings.badge.copy_link',
  markdown: 'ernestdefoe-lookout.forum.settings.badge.copy_markdown',
  html: 'ernestdefoe-lookout.forum.settings.badge.copy_html',
};
const DEFAULT_COLORS = { up: '#15803d', down: '#be123c' };

/** The member's label inside their own copied HTML: quotes or < must not break it. */
const htmlAttr = (s: string) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

interface Attrs extends ComponentAttrs {
  url: string; // the public status page URL
}

/**
 * Builds a badge.svg link with options (style, theme, label, colors), previews it, and copies
 * the link, Markdown or HTML. The badge server checks every option again; this only writes the link.
 */
export default class BadgeBuilder extends Component<Attrs> {
  style = 'flat';
  theme = 'default';
  label = '';
  custom = false;
  up = DEFAULT_COLORS.up;
  down = DEFAULT_COLORS.down;
  shownLabel = '';
  copied = '';

  link(): string {
    const q = new URLSearchParams();
    if (this.shownLabel.trim() !== '') q.set('label', this.shownLabel.trim());
    if (this.style !== 'flat') q.set('style', this.style);
    if (this.theme !== 'default') q.set('theme', this.theme);
    if (this.custom) {
      q.set('upColor', this.up.replace('#', ''));
      q.set('downColor', this.down.replace('#', ''));
    }
    const qs = q.toString();

    return `${this.attrs.url}/badge.svg${qs ? `?${qs}` : ''}`;
  }

  copy(kind: string, text: string) {
    navigator.clipboard?.writeText(text).then(
      () => {
        this.copied = kind;
        m.redraw();
      },
      () => {
        this.copied = '';
        m.redraw();
      }
    );
  }

  view(): Mithril.Children {
    const t = (k: string) => app.translator.trans(k);
    const link = this.link();
    const alt = this.shownLabel.trim() || 'status';
    const snippets: [string, string][] = [
      ['link', link],
      ['markdown', `[![${alt.replace(/[[\]\\]/g, '\\$&')}](${link})](${this.attrs.url})`],
      ['html', `<a href="${this.attrs.url}"><img src="${link.replace(/&/g, '&amp;')}" alt="${htmlAttr(alt)}"></a>`],
    ];

    return (
      <div className="Lookout-badge">
        <h3>{t('ernestdefoe-lookout.forum.settings.badge.title')}</h3>
        <p className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.badge.help')}</p>
        <div className="Lookout-row">
          <label className="Lookout-field Lookout-field--small">
            <span>{t('ernestdefoe-lookout.forum.settings.badge.style')}</span>
            <select className="FormControl" value={this.style} onchange={(e: Event) => (this.style = (e.target as HTMLSelectElement).value)}>
              {Object.keys(STYLES).map((s) => (
                <option value={s}>{t(STYLES[s])}</option>
              ))}
            </select>
          </label>
          <label className="Lookout-field Lookout-field--small">
            <span>{t('ernestdefoe-lookout.forum.settings.badge.theme')}</span>
            <select className="FormControl" value={this.theme} onchange={(e: Event) => (this.theme = (e.target as HTMLSelectElement).value)}>
              {Object.keys(THEMES).map((s) => (
                <option value={s}>{t(THEMES[s])}</option>
              ))}
            </select>
          </label>
          <label className="Lookout-field">
            <span>{t('ernestdefoe-lookout.forum.settings.badge.label')}</span>
            {/* the preview updates when the field is left, not on every key: each change fetches the badge (no bidi: it replaces onchange) */}
            <input
              className="FormControl"
              value={this.label}
              maxlength={32}
              placeholder="status"
              oninput={(e: Event) => (this.label = (e.target as HTMLInputElement).value)}
              onchange={() => (this.shownLabel = this.label)}
            />
          </label>
        </div>
        <label className="Lookout-check">
          <input type="checkbox" checked={this.custom} onchange={(e: Event) => (this.custom = (e.target as HTMLInputElement).checked)} />
          {t('ernestdefoe-lookout.forum.settings.badge.custom_colors')}
        </label>
        {this.custom ? (
          <div className="Lookout-row Lookout-badgeColors">
            <label className="Lookout-check">
              <input type="color" value={this.up} onchange={(e: Event) => (this.up = (e.target as HTMLInputElement).value)} />
              {t('ernestdefoe-lookout.forum.settings.badge.up_color')}
            </label>
            <label className="Lookout-check">
              <input type="color" value={this.down} onchange={(e: Event) => (this.down = (e.target as HTMLInputElement).value)} />
              {t('ernestdefoe-lookout.forum.settings.badge.down_color')}
            </label>
            <span className="Lookout-help">{t('ernestdefoe-lookout.forum.settings.badge.contrast_note')}</span>
          </div>
        ) : null}
        <div className="Lookout-badgePreview">
          <img src={link} alt={alt} height={20} />
        </div>
        {snippets.map(([kind, text]) => (
          <div className="Lookout-badgeSnippet">
            <code>{text}</code>
            <Button className="Button Button--small" onclick={() => this.copy(kind, text)}>
              {this.copied === kind ? t('ernestdefoe-lookout.forum.settings.badge.copied') : t(COPY[kind])}
            </Button>
          </div>
        ))}
      </div>
    );
  }
}
