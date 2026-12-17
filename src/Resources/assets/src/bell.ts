/**
 * NotifyKitBundle header bell (contract §8.1). Progressive enhancement of `bell/_bell.html.twig`: the <details>
 * disclosure works without JavaScript (its panel links to the inbox page); with this script it loads the menu the first
 * time it opens, marks rows read / unread (`fetch` + `X-CSRF-TOKEN`), marks a row read when it is opened (waits at
 * most 1.5 s before following the link), *Mark all as read*, closes on Escape or an outside click, and follows the
 * unread badge in realtime: Mercure (private topic), a host event (`nowo-notify-kit:updated` on document, detail
 * `{unread}`), or a bounded poll paused while the tab is hidden. The count is announced by a polite live region.
 *
 * No framework: `attach()` binds one element once (the IIFE binds every `[data-nowo-notify-kit-bell]`; the Stimulus
 * peer `nowo-notify-kit--bell` calls the same).
 */

export const UPDATED_EVENT = 'nowo-notify-kit:updated';

/** Longest wait before following a link while the row is marked read. */
export const OPEN_WAIT_MS = 1500;

/** Shortest poll interval. */
export const MIN_POLL_SECONDS = 10;

/**
 * Consecutive Mercure stream errors (no message or open in between) after which the bell gives up the stream and polls
 * instead: an expired or replaced subscriber cookie, or a hub answering 401, makes the browser retry forever.
 */
export const MAX_STREAM_ERRORS = 3;

type JsonAnswer = { ok?: boolean; unreadCount?: number; unread?: number | boolean };

const bound = new WeakMap<HTMLElement, NotifyKitBell>();

export class NotifyKitBell {
  private readonly root: HTMLDetailsElement;
  private readonly panel: HTMLElement | null;
  private readonly badge: HTMLElement | null;
  private readonly live: HTMLElement | null;
  private readonly summary: HTMLElement | null;
  private readonly name: HTMLElement | null;
  private loaded = false;
  private stale = false;
  private loading: Promise<void> | null = null;
  private unread: number;
  private etag: string | null = null;
  private timer: ReturnType<typeof setTimeout> | null = null;
  private lastPoll = 0;
  private source: EventSource | null = null;
  private streamErrors = 0;
  private readonly cleanups: Array<() => void> = [];

  /**
   * Binds $element once and returns its bell.
   *
   * @param element The `[data-nowo-notify-kit-bell]` <details> element.
   * @returns The bell bound to that element.
   */
  static attach(element: HTMLElement): NotifyKitBell {
    const existing = bound.get(element);
    if (existing) {
      return existing;
    }
    const bell = new NotifyKitBell(element as HTMLDetailsElement);
    bound.set(element, bell);

    return bell;
  }

  /**
   * Reads the bell parts and starts the listeners and the realtime source.
   *
   * @param root The <details> element of the bell.
   */
  private constructor(root: HTMLDetailsElement) {
    this.root = root;
    this.panel = root.querySelector<HTMLElement>('[data-nowo-notify-kit-panel]');
    this.badge = root.querySelector<HTMLElement>('[data-nowo-notify-kit-badge]');
    this.summary = root.querySelector<HTMLElement>('summary');
    this.name = root.querySelector<HTMLElement>('[data-nowo-notify-kit-name]');
    this.live = root.parentElement?.querySelector<HTMLElement>('[data-nowo-notify-kit-live]') ?? null;
    this.unread = Number.parseInt(this.badge?.textContent ?? '0', 10) || 0;

    this.listen(root, 'toggle', () => this.onToggle());
    this.listen(this.panel, 'click', (event) => this.onClick(event as MouseEvent));
    this.listen(document, 'keydown', (event) => this.onKey(event as KeyboardEvent));
    this.listen(document, 'click', (event) => this.onOutside(event));
    this.listen(document, UPDATED_EVENT, (event) => this.onUpdated((event as CustomEvent<{ unread?: unknown }>).detail?.unread));
    this.startRealtime();
  }

  /** Current unread count. */
  get count(): number {
    return this.unread;
  }

  /** Stops every listener, stream and timer. */
  destroy(): void {
    this.cleanups.splice(0).forEach((cleanup) => cleanup());
    this.source?.close();
    this.source = null;
    this.stopPoll();
    bound.delete(this.root);
  }

  /**
   * Shows $count on the badge, in the button's (visually hidden) name and, when it changed, in the live region.
   *
   * @param count The unread count (negative or fractional values are clamped).
   */
  setCount(count: number): void {
    const value = Math.max(0, Math.trunc(count));
    const changed = value !== this.unread;
    this.unread = value;
    if (this.badge) {
      this.badge.textContent = value > 99 ? '99+' : String(value);
      this.badge.hidden = value === 0;
    }
    const text = (this.root.dataset.unreadLabel ?? '__count__').replace('__count__', String(value));
    if (this.name) {
      this.name.textContent = `${this.root.dataset.label ?? ''} (${text})`;
    }
    if (changed && this.live) {
      this.live.textContent = text;
    }
  }

  /**
   * Loads (or reloads) the menu fragment into the panel.
   *
   * @returns Resolves once the fragment (or the error message) is in the panel.
   */
  load(): Promise<void> {
    if (this.loading) {
      return this.loading;
    }
    const url = this.root.dataset.menuUrl;
    if (!url || !this.panel) {
      return Promise.resolve();
    }
    const panel = this.panel;
    if (!this.loaded) {
      panel.replaceChildren(this.message('loadingLabel', 'nowo-notify-kit-menu__loading'));
    }
    // No redirects (an expired session would answer with the login page) and HTML only; then only the menu element of
    // the fragment is kept, anything around it is dropped.
    this.loading = fetch(url, { credentials: 'same-origin', redirect: 'error', headers: { Accept: 'text/html' } })
      .then((response) => {
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').startsWith('text/html')) {
          throw new Error(String(response.status));
        }

        return response.text();
      })
      .then((html) => {
        const template = document.createElement('template');
        template.innerHTML = html;
        const menu = template.content.querySelector<HTMLElement>('[data-nowo-notify-kit-menu]');
        if (!menu) {
          throw new Error('menu');
        }
        panel.replaceChildren(menu);
        this.loaded = true;
        this.stale = false;
        if (menu.dataset.unread !== undefined) {
          this.setCount(Number.parseInt(menu.dataset.unread, 10) || 0);
        }
      })
      .catch(() => {
        panel.replaceChildren(this.message('errorLabel', 'nowo-notify-kit-menu__empty'));
      })
      .finally(() => {
        this.loading = null;
      });

    return this.loading;
  }

  /**
   * Marks the row $id read (true) or unread (false); resolves with whether the server accepted it.
   *
   * @param id The notification id.
   * @param read True to mark it read, false to mark it unread.
   * @returns Whether the server accepted the change.
   */
  mark(id: string, read: boolean): Promise<boolean> {
    const template = read ? this.root.dataset.readUrl : this.root.dataset.unreadUrl;
    const placeholder = this.root.dataset.idPlaceholder ?? '';
    if (!template || placeholder === '') {
      return Promise.resolve(false);
    }

    return this.post(template.replace(placeholder, id)).then((answer) => {
      if (!answer?.ok) {
        return false;
      }
      const item = this.item(id);
      if (item) {
        this.paint(item, !read);
      }

      return true;
    });
  }

  /**
   * *Mark all as read*.
   *
   * @returns Whether the server accepted the change.
   */
  markAll(): Promise<boolean> {
    const url = this.root.dataset.readAllUrl;
    if (!url) {
      return Promise.resolve(false);
    }

    return this.post(url).then((answer) => {
      if (!answer?.ok) {
        return false;
      }
      this.panel?.querySelectorAll<HTMLElement>('[data-id]').forEach((item) => this.paint(item, false));
      this.panel?.querySelector('[data-action="read-all"]')?.remove();

      return true;
    });
  }

  /**
   * One poll of the count (`If-None-Match`); skipped while the tab is hidden.
   *
   * @returns Resolves once the poll answered (or failed).
   */
  poll(): Promise<void> {
    const url = this.root.dataset.countUrl;
    if (!url || document.visibilityState === 'hidden') {
      return Promise.resolve();
    }
    this.lastPoll = Date.now();
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (this.etag) {
      headers['If-None-Match'] = this.etag;
    }

    return fetch(url, { credentials: 'same-origin', headers })
      .then((response) => {
        if (response.status !== 200) {
          return;
        }
        this.etag = response.headers.get('ETag');

        return response.json().then((data: JsonAnswer) => this.onUpdated(data.unread));
      })
      .catch(() => undefined);
  }

  /** Loads the menu when the panel opens for the first time or after the count changed. */
  private onToggle(): void {
    if (this.root.open && (!this.loaded || this.stale)) {
      void this.load();
    }
  }

  /**
   * Handles the panel actions: mark all read, toggle one row, open one row.
   *
   * @param event The click inside the panel.
   */
  private onClick(event: MouseEvent): void {
    const target = event.target instanceof Element ? event.target : null;
    const action = target?.closest<HTMLElement>('[data-action]');
    if (!action) {
      return;
    }
    const item = action.closest<HTMLElement>('[data-id]');
    const id = item?.dataset.id;
    switch (action.dataset.action) {
      case 'read-all':
        event.preventDefault();
        void this.markAll();
        break;
      case 'toggle':
        event.preventDefault();
        if (id) {
          void this.mark(id, item.dataset.unread === '1');
        }
        break;
      case 'open':
        this.open(event, action, item, id);
        break;
    }
  }

  /**
   * Marks an unread row read before following its link (waits at most {@link OPEN_WAIT_MS}).
   *
   * @param event The click on the link.
   * @param link The link element.
   * @param item The row of the link.
   * @param id The notification id of the row.
   */
  private open(event: MouseEvent, link: HTMLElement, item: HTMLElement | null | undefined, id: string | undefined): void {
    const href = link.getAttribute('href');
    if (!id || item?.dataset.unread !== '1' || !href) {
      return;
    }
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      void this.mark(id, true);

      return;
    }
    event.preventDefault();
    const wait = new Promise<boolean>((resolve) => setTimeout(() => resolve(false), OPEN_WAIT_MS));
    void Promise.race([this.mark(id, true), wait]).finally(() => window.location.assign(href));
  }

  /**
   * Closes the open panel on Escape and gives the focus back to the button.
   *
   * @param event The key event.
   */
  private onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape' && this.root.open) {
      this.root.open = false;
      this.summary?.focus();
    }
  }

  /**
   * Closes the open panel on a click outside the bell.
   *
   * @param event The document click.
   */
  private onOutside(event: Event): void {
    if (this.root.open && event.target instanceof Node && !this.root.contains(event.target)) {
      this.root.open = false;
    }
  }

  /**
   * Applies a new unread count from the realtime source, a host event or a poll.
   *
   * @param unread The unread count (anything else is ignored).
   */
  private onUpdated(unread: unknown): void {
    if (typeof unread !== 'number' || !Number.isFinite(unread)) {
      return;
    }
    if (unread !== this.unread) {
      this.stale = true;
      if (this.root.open) {
        void this.load();
      }
    }
    this.setCount(unread);
  }

  /** Starts the configured realtime source: Mercure stream, poll, or none. */
  private startRealtime(): void {
    const mode = this.root.dataset.realtime;
    const hub = this.root.dataset.hubUrl;
    const topic = this.root.dataset.topic;
    if (mode === 'mercure' && hub && topic && typeof EventSource !== 'undefined') {
      const url = new URL(hub, window.location.href);
      url.searchParams.append('topic', topic);
      this.source = new EventSource(url.toString(), { withCredentials: true });
      this.source.onopen = () => {
        this.streamErrors = 0;
      };
      this.source.onerror = () => this.onStreamError();
      this.source.onmessage = (message: MessageEvent<string>) => {
        this.streamErrors = 0;
        try {
          const data = JSON.parse(message.data) as { event?: string; unread?: unknown };
          if (data.event === 'notify.updated') {
            this.onUpdated(data.unread);
          }
        } catch {
          // Not a bell payload.
        }
      };

      return;
    }
    if (mode === 'poll') {
      this.startPolling();
    }
  }

  /**
   * The stream failed. A closed stream (the hub refused it) or {@see MAX_STREAM_ERRORS} errors in a row: close it, poll
   * the count at once to re-sync, then keep polling.
   */
  private onStreamError(): void {
    const source = this.source;
    if (!source) {
      return;
    }
    this.streamErrors++;
    if (source.readyState !== 2 /* EventSource.CLOSED */ && this.streamErrors < MAX_STREAM_ERRORS) {
      return;
    }
    source.close();
    this.source = null;
    this.startPolling();
    void this.poll();
  }

  /** Polls the count on a timer, paused while the tab is hidden. */
  private startPolling(): void {
    this.listen(document, 'visibilitychange', () => this.onVisibility());
    this.schedule();
  }

  /**
   * The poll interval.
   *
   * @returns Milliseconds, at least {@link MIN_POLL_SECONDS} seconds.
   */
  private interval(): number {
    return Math.max(MIN_POLL_SECONDS, Number.parseInt(this.root.dataset.pollSeconds ?? '60', 10) || 60) * 1000;
  }

  /** Schedules the next poll. */
  private schedule(): void {
    this.stopPoll();
    this.timer = setTimeout(() => {
      void this.poll().finally(() => this.schedule());
    }, this.interval());
  }

  /** Stops polling while the tab is hidden; polls at once on return when the interval elapsed. */
  private onVisibility(): void {
    if (document.visibilityState === 'hidden') {
      this.stopPoll();

      return;
    }
    if (Date.now() - this.lastPoll >= this.interval()) {
      void this.poll().finally(() => this.schedule());
    } else {
      this.schedule();
    }
  }

  /** Clears the pending poll timer. */
  private stopPoll(): void {
    if (this.timer !== null) {
      clearTimeout(this.timer);
      this.timer = null;
    }
  }

  /**
   * Posts a CSRF-protected action and applies the returned unread count.
   *
   * @param url The action URL.
   * @returns The JSON answer, or null when the request failed.
   */
  private post(url: string): Promise<JsonAnswer | null> {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.root.dataset.csrfToken ?? '' },
    })
      .then((response) => response.json() as Promise<JsonAnswer>)
      .then((answer) => {
        if (answer.ok && typeof answer.unreadCount === 'number') {
          this.setCount(answer.unreadCount);
        }

        return answer;
      })
      .catch(() => null);
  }

  /**
   * Finds the row of a notification in the panel.
   *
   * @param id The notification id.
   * @returns The row element, or null.
   */
  private item(id: string): HTMLElement | null {
    for (const item of this.panel?.querySelectorAll<HTMLElement>('[data-id]') ?? []) {
      if (item.dataset.id === id) {
        return item;
      }
    }

    return null;
  }

  /**
   * Shows a row as read or unread and updates its toggle label.
   *
   * @param item The row element.
   * @param unread Whether the row is unread.
   */
  private paint(item: HTMLElement, unread: boolean): void {
    item.dataset.unread = unread ? '1' : '0';
    item.classList.toggle('is-unread', unread);
    const toggle = item.querySelector<HTMLElement>('[data-action="toggle"]');
    const label = unread ? toggle?.dataset.labelRead : toggle?.dataset.labelUnread;
    if (toggle && label) {
      toggle.setAttribute('aria-label', label);
    }
  }

  /**
   * Builds a status paragraph from a translated data attribute.
   *
   * @param key The data attribute holding the text.
   * @param className The CSS class of the paragraph.
   * @returns The paragraph element.
   */
  private message(key: 'loadingLabel' | 'errorLabel', className: string): HTMLElement {
    const paragraph = document.createElement('p');
    paragraph.className = className;
    paragraph.textContent = this.root.dataset[key] ?? '';

    return paragraph;
  }

  /**
   * Adds a listener that destroy() removes.
   *
   * @param target The event target (nothing happens when null).
   * @param type The event type.
   * @param handler The listener.
   */
  private listen(target: EventTarget | null, type: string, handler: (event: Event) => void): void {
    if (!target) {
      return;
    }
    target.addEventListener(type, handler);
    this.cleanups.push(() => target.removeEventListener(type, handler));
  }
}

/**
 * Binds every bell under $scope.
 *
 * @param scope The node to search (default: the document).
 * @returns The bells bound.
 */
export function attachAll(scope: ParentNode = document): NotifyKitBell[] {
  return Array.from(scope.querySelectorAll<HTMLElement>('[data-nowo-notify-kit-bell]'), (element) => NotifyKitBell.attach(element));
}
