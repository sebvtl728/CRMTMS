/** CRM › Partenaires: shared types and the French amount helpers of the screen. */

export interface Option {
    id: string;
    label: string;
}

export interface PartnerOption {
    id: string;
    name: string;
    kinds: ('subcontractor' | 'reseller')[];
}

export type Direction = 'subcontracting' | 'resale';
export type InvoicedBy = 'us' | 'partner';
export type ShareMode = 'amount' | 'percent';

export interface OfferRow {
    id: string;
    organisation_id: string;
    partner: string | null;
    direction: Direction;
    invoiced_by: InvoicedBy;
    label: string;
    training_id: string | null;
    das_id: string | null;
    das: string | null;
    unit_id: string;
    unit: string | null;
    unit_price_cents: number;
    share_mode: ShareMode;
    share_amount_cents: number | null;
    share_rate_bp: number | null;
    notes: string | null;
    archived: boolean;
    sales_count: number;
}

export interface SaleRow {
    id: string;
    performed_on: string;
    direction: Direction;
    invoiced_by: InvoicedBy;
    partner_offer_id: string;
    partner: string | null;
    label: string | null;
    unit: string | null;
    organisation_id: string | null;
    person_id: string | null;
    client: string | null;
    das_id: string | null;
    das: string | null;
    responsible: string | null;
    responsible_user_id: string | null;
    quantity: string;
    unit_price_cents: number;
    share_mode: ShareMode;
    share_amount_cents: number | null;
    share_rate_bp: number | null;
    fees_cents: number;
    actual_reference: string | null;
    notes: string | null;
    sale_cents: number;
    planned_share_cents: number;
    share_cents: number;
    planned_margin_cents: number;
    margin_cents: number;
    actual: boolean;
    markup_rate: string | null;
    margin_rate: string | null;
}

export interface Totals {
    count: number;
    sale_cents: number;
    share_cents: number;
    fees_cents: number;
    margin_cents: number;
    us_margin_cents: number;
    partner_margin_cents: number;
}

export const DIRECTIONS: Record<Direction, string> = { subcontracting: 'Sous-traitance', resale: 'Revente' };

const typed = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const rate = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** « 1 800,50 » or « 1800.5 » as cents; null when empty or not a number. */
export function parseCents(text: string): number | null {
    const clean = text.replace(/[\s\u00a0\u202f€%]/g, '').replace(',', '.');
    if (!/^\d+(\.\d+)?$/.test(clean)) return null;

    return Math.round(Number(clean) * 100);
}

/** Cents as typed in a field (« 1 800,00 »). */
export function centsField(cents: number | null | undefined): string {
    return cents === null || cents === undefined ? '' : typed.format(cents / 100);
}

/** Basis points as typed in a field (« 12,5 »). */
export function rateField(bp: number | null | undefined): string {
    return bp === null || bp === undefined ? '' : rate.format(bp / 100);
}

/** The partner's share as read in a list: « 25 % » or « 900 € / Jour ». */
export function shareLabel(
    mode: ShareMode,
    amountCents: number | null,
    rateBp: number | null,
    unit: string | null,
    euros: (c: number) => string,
): string {
    return mode === 'percent' ? `${rateField(rateBp)} %` : `${euros(amountCents ?? 0)}${unit ? ` / ${unit.toLowerCase()}` : ''}`;
}

/**
 * Preview of the margin while typing (the server computes the saved one, the
 * same way, in cents).
 */
export function previewMargin(quantity: string, unitPrice: string, mode: ShareMode, share: string, fees: string) {
    const qty = Number(quantity.replace(/\s/g, '').replace(',', '.'));
    const price = parseCents(unitPrice);
    if (!Number.isFinite(qty) || qty <= 0 || price === null) return null;
    const sale = Math.round(qty * price);
    const shareValue = mode === 'percent' ? Math.round((sale * (parseCents(share) ?? 0)) / 10000) : Math.round(qty * (parseCents(share) ?? 0));
    const feeCents = parseCents(fees) ?? 0;
    const margin = sale - shareValue - feeCents;

    return {
        sale,
        share: shareValue,
        margin,
        markup: sale > 0 ? Math.round((margin * 1000) / sale) / 10 : null,
        marginRate: shareValue + feeCents > 0 ? Math.round((margin * 1000) / (shareValue + feeCents)) / 10 : null,
    };
}
