import Component, { type ComponentAttrs } from 'flarum/common/Component';

interface RingAttrs extends ComponentAttrs {
  pct: number | null;
  size?: number;
  label?: string;
}

/** The uptime ring in the hero. */
export default class Ring extends Component<RingAttrs> {
  view() {
    const { pct, size = 132, label } = this.attrs;
    const r = size / 2 - 10;
    const c = 2 * Math.PI * r;
    const p = pct === null ? 0 : Math.max(0, Math.min(100, pct));
    const color = pct === null ? '#3d4044' : p >= 99 ? '#22c55e' : p >= 95 ? '#f59e0b' : '#f43f5e';
    return (
      <svg className="Lookout-ring" width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label={label}>
        <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#2c2e33" stroke-width="11" />
        <circle
          cx={size / 2}
          cy={size / 2}
          r={r}
          fill="none"
          stroke={color}
          stroke-width="11"
          stroke-linecap="round"
          stroke-dasharray={c.toFixed(1)}
          stroke-dashoffset={(c * (1 - p / 100)).toFixed(1)}
          transform={`rotate(-90 ${size / 2} ${size / 2})`}
        />
        <text x={size / 2} y={size / 2 + 2} text-anchor="middle" className="Lookout-ringPct">
          {pct === null ? '—' : p.toFixed(p === 100 ? 0 : 2) + '%'}
        </text>
        <text x={size / 2} y={size / 2 + 22} text-anchor="middle" className="Lookout-ringSub">
          24 h
        </text>
      </svg>
    );
  }
}
