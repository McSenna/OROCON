export type CacheSession = Readonly<{ accountId: number; epoch: number }>;
export type CacheStorage = {
  getItem: (key: string) => Promise<string | null>;
  setItem: (key: string, value: string) => Promise<void>;
  getAllKeys: () => Promise<readonly string[]>;
  multiRemove: (keys: string[]) => Promise<void>;
  removeItem: (key: string) => Promise<void>;
};
const PREFIX = '@oroconnect/protected/v1/';
const legacyProtected = /^(dashboard|profile|vc|requests):/;

/** Serial storage ownership prevents late writes resurrecting data after logout. */
export function createProtectedCache(storage: CacheStorage) {
  let session: CacheSession | null = null;
  let epoch = 0;
  let pending: Promise<unknown> = Promise.resolve();
  const disabled = new WeakSet<CacheSession>();
  const enqueue = <T,>(operation: () => Promise<T>): Promise<T> => {
    const result = pending.then(operation, operation);
    pending = result.catch(() => undefined);
    return result;
  };
  const isCurrent = (scope: CacheSession | null) => scope !== null && scope === session;
  const keyFor = (scope: CacheSession, key: string) => `${PREFIX}${scope.accountId}/${key}`;
  return {
    isCurrent,
    startSession(accountId: number | null, preserveAccountCache = false): CacheSession | null {
      epoch += 1;
      session = accountId && Number.isSafeInteger(accountId) ? { accountId, epoch } : null;
      const scope = session;
      const retainedPrefix = scope && preserveAccountCache ? `${PREFIX}${scope.accountId}/` : null;
      void enqueue(async () => {
        const keys = await storage.getAllKeys();
        const remove = keys.filter((key) => legacyProtected.test(key) || (key.startsWith(PREFIX) && (!retainedPrefix || !key.startsWith(retainedPrefix))));
        if (remove.length) await storage.multiRemove(remove);
      }).catch(() => { if (scope) disabled.add(scope); });
      return scope;
    },
    whenIdle: () => pending.then(() => undefined),
    read<T>(scope: CacheSession, key: string): Promise<T | null> {
      return enqueue(async () => {
        if (!isCurrent(scope) || disabled.has(scope)) return null;
        const value = await storage.getItem(keyFor(scope, key));
        if (!isCurrent(scope) || !value) return null;
        try {
          const entry = JSON.parse(value);
          return entry.version === 1 && entry.owner === scope.accountId && Object.prototype.hasOwnProperty.call(entry, 'value') ? entry.value as T : null;
        } catch { return null; }
      });
    },
    write<T>(scope: CacheSession, key: string, value: T): Promise<void> {
      return enqueue(async () => {
        if (!isCurrent(scope) || disabled.has(scope)) return;
        await storage.setItem(keyFor(scope, key), JSON.stringify({ version: 1, owner: scope.accountId, value }));
      });
    },
    remove(scope: CacheSession, key: string): Promise<void> {
      return enqueue(async () => { if (isCurrent(scope)) await storage.removeItem(keyFor(scope, key)); });
    },
  };
}
export type ProtectedCache = ReturnType<typeof createProtectedCache>;
