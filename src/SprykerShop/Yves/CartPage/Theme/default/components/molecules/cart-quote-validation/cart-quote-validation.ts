import Component from 'ShopUi/models/component';
import AjaxProvider, { EVENT_FETCHED, EVENT_FETCHING } from 'ShopUi/components/molecules/ajax-provider/ajax-provider';
import { error } from 'ShopUi/app/logger';

const ACTIVITY_EVENTS = ['pointerdown', 'keydown', 'input', 'scroll'];
const EVENT_PAGE_HIDE = 'pagehide';
const EDITABLE_FIELD_SELECTOR = 'input, textarea, select, [contenteditable]';
const HTTP_STATUS_OK = 200;
const MILLISECONDS_IN_SECOND = 1000;
const MAXIMUM_RETRIES = 1;

export default class CartQuoteValidation extends Component {
    protected provider: AjaxProvider;
    protected target: HTMLElement;
    protected listeners = new AbortController();
    protected fetchingProviders = new Set<AjaxProvider>();
    protected dueInElement: Element | null = null;
    protected dueAt: number | null = null;
    protected lastActivityAt = 0;
    protected failedAttempts = 0;
    protected timer = 0;

    protected init(): void {
        this.provider = this.querySelector<AjaxProvider>(`.${this.providerClassName}`);
        this.target = document.querySelector<HTMLElement>(`.${this.targetClassName}`);

        if (!this.provider || !this.target) {
            error(
                `Cart quote validation: no ajax provider ".${this.providerClassName}" inside the component or no cart ` +
                    `element ".${this.targetClassName}" on the page, so the quote is not validated in the background. ` +
                    `Check the provider-class-name and target-class-name attributes.`,
            );

            return;
        }

        this.lastActivityAt = Date.now();
        this.mapEvents();
        this.onCartAnswer();
    }

    disconnectedCallback(): void {
        this.listeners.abort();
        window.clearTimeout(this.timer);
    }

    protected mapEvents(): void {
        const options = { capture: true, signal: this.listeners.signal };

        document.addEventListener(EVENT_FETCHING, (event: Event) => this.onFetching(event), options);
        document.addEventListener(EVENT_FETCHED, (event: Event) => this.onFetched(event), options);
        ACTIVITY_EVENTS.forEach((eventName: string) => {
            document.addEventListener(eventName, () => (this.lastActivityAt = Date.now()), {
                ...options,
                passive: true,
            });
        });
        window.addEventListener(EVENT_PAGE_HIDE, () => this.cancelPendingValidation(), {
            signal: this.listeners.signal,
        });
    }

    protected onFetching(event: Event): void {
        const provider = event.target;

        if (!(provider instanceof AjaxProvider)) {
            return;
        }

        if (this.deferralHeader) {
            provider.headers.set(this.deferralHeader, '1');
        }
        this.fetchingProviders.add(provider);
        window.clearTimeout(this.timer);
    }

    protected onFetched(event: Event): void {
        if (!(event.target instanceof AjaxProvider)) {
            return;
        }

        if (event.target !== this.provider) {
            this.lastActivityAt = Date.now();
            queueMicrotask(() => this.onCartAnswer());

            return;
        }

        if (this.provider.xhr.status !== HTTP_STATUS_OK) {
            event.stopImmediatePropagation();
        }
    }

    protected onCartAnswer(): void {
        const dueInElement = this.findDueInElement();

        if (dueInElement !== this.dueInElement) {
            this.dueInElement = dueInElement;
            this.dueAt = dueInElement
                ? Date.now() + Number(dueInElement.getAttribute(this.dueInAttribute)) * MILLISECONDS_IN_SECOND
                : null;
            this.failedAttempts = 0;
        }

        this.schedule();
    }

    protected schedule(): void {
        window.clearTimeout(this.timer);

        if (this.dueAt === null) {
            return;
        }

        const now = Date.now();
        const delay = Math.max(this.dueAt - now, this.lastActivityAt + this.idleDelay - now, 0);

        this.timer = window.setTimeout(() => this.onTimer(), delay);
    }

    protected cancelPendingValidation(): void {
        window.clearTimeout(this.timer);
        this.dueAt = null;
        this.dueInElement = null;
    }

    protected onTimer(): void {
        if (document.hidden) {
            this.cancelPendingValidation();

            return;
        }

        if (this.isCartRequestInFlight()) {
            return;
        }

        if (this.isFieldFocused()) {
            this.lastActivityAt = Date.now();
        }

        if (Date.now() < this.lastActivityAt + this.idleDelay) {
            this.schedule();

            return;
        }

        this.validate();
    }

    protected isFieldFocused(): boolean {
        const focusedElement = document.activeElement;

        return (
            focusedElement !== null &&
            this.target.contains(focusedElement) &&
            focusedElement.matches(EDITABLE_FIELD_SELECTOR)
        );
    }

    protected isCartRequestInFlight(): boolean {
        return Array.from(this.fetchingProviders).some((provider: AjaxProvider) => provider.isFetching);
    }

    protected async validate(): Promise<void> {
        this.dueAt = null;

        try {
            await this.provider.fetch();
        } catch (reason) {
            this.onValidationFailed(reason);

            return;
        }

        window.clearTimeout(this.timer);
        this.dueAt = null;
        this.failedAttempts = 0;
        this.dueInElement = this.findDueInElement();
    }

    protected onValidationFailed(reason: unknown): void {
        this.failedAttempts++;

        if (this.failedAttempts > MAXIMUM_RETRIES) {
            error(
                `Cart quote validation: the background request to ${this.provider.url} failed again (${reason}). ` +
                    `It is not retried before the next cart answer, which validates on the next due point.`,
            );

            return;
        }

        error(
            `Cart quote validation: the background request to ${this.provider.url} failed (${reason}). ` +
                `It is retried once, when the shopper is idle again.`,
        );
        this.dueAt = Date.now();
        this.schedule();
    }

    protected findDueInElement(): Element | null {
        return this.target.querySelector(`:scope > [${this.dueInAttribute}]`);
    }

    protected get providerClassName(): string {
        return this.getAttribute('provider-class-name');
    }

    protected get targetClassName(): string {
        return this.getAttribute('target-class-name');
    }

    protected get dueInAttribute(): string {
        return this.getAttribute('due-in-attribute');
    }

    protected get deferralHeader(): string {
        return this.getAttribute('deferral-header');
    }

    protected get idleDelay(): number {
        return Number(this.getAttribute('idle-delay'));
    }
}
