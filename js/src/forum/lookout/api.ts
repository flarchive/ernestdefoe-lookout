import app from 'flarum/forum/app';

/** Plain JSON:API calls for Lookout (no store models: these records never mix with forum data). */
export type Attrs = Record<string, any>;
export interface Row<A = Attrs> {
  id: string;
  attributes: A;
}

export function api<T = any>(method: string, path: string, attributes?: Attrs, type?: string, id?: string): Promise<T> {
  const body = attributes ? { data: { type, ...(id ? { id } : {}), attributes } } : undefined;
  // 503 = Lookout's database is unreachable: the page shows its own notice, no error alert
  return app.request<T>({ method, url: app.forum.attribute('apiUrl') + path, body, errorHandler: (e) => (e.status === 503 ? undefined : false) });
}

export async function list(type: string, query = ''): Promise<Row[]> {
  const res = await api<{ data: Row[] }>('GET', `/${type}${query}`);
  return res.data;
}

type Kind = 'up' | 'down' | 'warn' | 'muted';
const tr = (key: string) => String(app.translator.trans(key));
export const STATE: Record<string, { kind: Kind; label: () => string }> = {
  up: { kind: 'up', label: () => tr('ernestdefoe-lookout.forum.state.up') },
  down: { kind: 'down', label: () => tr('ernestdefoe-lookout.forum.state.down') },
  suspect: { kind: 'warn', label: () => tr('ernestdefoe-lookout.forum.state.suspect') },
  confirming: { kind: 'warn', label: () => tr('ernestdefoe-lookout.forum.state.confirming') },
  blocked: { kind: 'warn', label: () => tr('ernestdefoe-lookout.forum.state.blocked') },
  new: { kind: 'muted', label: () => tr('ernestdefoe-lookout.forum.state.new') },
  paused: { kind: 'muted', label: () => tr('ernestdefoe-lookout.forum.state.paused') },
  plan_paused: { kind: 'muted', label: () => tr('ernestdefoe-lookout.forum.state.plan_paused') },
  unverified: { kind: 'warn', label: () => tr('ernestdefoe-lookout.forum.state.unverified') },
};

export function stateOf(m: Attrs): { kind: Kind; label: string } {
  if (m.state === 'up' && m.degraded) return { kind: 'warn', label: tr('ernestdefoe-lookout.forum.state.degraded') };
  const s = STATE[m.state] || STATE.new;
  return { kind: s.kind, label: s.label() };
}

const TYPES: Record<string, () => string> = {
  flarum: () => tr('ernestdefoe-lookout.forum.types.flarum'),
  http: () => tr('ernestdefoe-lookout.forum.types.http'),
  tcp: () => tr('ernestdefoe-lookout.forum.types.tcp'),
  heartbeat: () => tr('ernestdefoe-lookout.forum.types.heartbeat'),
};
export function typeLabel(type: string): string {
  return (TYPES[type] || TYPES.http)();
}

export const METHOD_LABEL: Record<'dns' | 'file' | 'meta', () => string> = {
  dns: () => tr('ernestdefoe-lookout.forum.add.method_dns'),
  file: () => tr('ernestdefoe-lookout.forum.add.method_file'),
  meta: () => tr('ernestdefoe-lookout.forum.add.method_meta'),
};

const TILES = ['#7c3aed', '#0f766e', '#2563eb', '#b45309', '#be123c', '#4338ca', '#047857', '#9333ea'];
export function tileColor(id: string | number): string {
  return TILES[Number(id) % TILES.length];
}

export function ago(ts: number | null | undefined): string {
  if (!ts) return '—';
  const s = Math.max(0, Math.round(Date.now() / 1000 - ts));
  if (s < 90) return s + 's';
  if (s < 5400) return Math.round(s / 60) + ' min';
  if (s < 172800) return Math.round(s / 3600) + ' h';
  return Math.round(s / 86400) + ' days';
}

export function certDays(ts: number | null | undefined): number | null {
  return ts ? Math.floor((ts - Date.now() / 1000) / 86400) : null;
}

/** The domain to prove for a host: its last two labels, three for co.uk-style names. */
export function guessDomain(host: string): string {
  const parts = host.toLowerCase().replace(/\.$/, '').split('.');
  const two = ['co', 'com', 'org', 'net', 'ac', 'gov', 'edu'];
  if (parts.length > 2 && two.includes(parts[parts.length - 2]) && parts[parts.length - 1].length === 2) return parts.slice(-3).join('.');
  return parts.slice(-2).join('.');
}

export function hostOf(url: string): string {
  try {
    return new URL(url).hostname;
  } catch {
    return '';
  }
}
