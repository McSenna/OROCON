export type DashboardFeedState<T> =
  | { kind: 'loading' }
  | { kind: 'error' }
  | { kind: 'empty' }
  | { kind: 'items'; items: T[] };

/** Keep transport failures distinct from a successfully loaded empty feed. */
export function dashboardFeedState<T>(loading: boolean, failed: boolean, items: T[]): DashboardFeedState<T> {
  if (loading) return { kind: 'loading' };
  if (failed) return { kind: 'error' };
  return items.length === 0 ? { kind: 'empty' } : { kind: 'items', items };
}
