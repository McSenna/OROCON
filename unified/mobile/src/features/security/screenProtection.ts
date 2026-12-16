export interface ScreenProtectionNative {
  protectScreen(): Promise<string>;
  releaseScreen(token: string): Promise<void>;
}

/** Late native acquisition after unmount releases its OWN lease, never another screen's. */
export class ScreenProtectionLease {
  private token: string | null = null;
  private retired = false;
  private started = false;
  constructor(private readonly native: ScreenProtectionNative) {}
  async acquire(): Promise<boolean> {
    if (this.started || this.retired) throw Error('SCREEN_PROTECTION_LEASE_CONSUMED');
    this.started = true;
    const token = await this.native.protectScreen();
    if (typeof token !== 'string' || !/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(token)) throw Error('SCREEN_PROTECTION_UNAVAILABLE');
    if (this.retired) { await this.native.releaseScreen(token); return false; }
    this.token = token;
    return true;
  }
  async release(): Promise<void> {
    this.retired = true;
    const token = this.token; this.token = null;
    if (token) await this.native.releaseScreen(token);
  }
}
