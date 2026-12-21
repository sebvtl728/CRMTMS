import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { amountInput, type Option } from '@/lib/crm';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';

export interface QuoteTrainingOption extends Option {
    title: string;
    das_id: string;
    /** Price HT for the target of the opportunity (« 1200.00 »), null when missing. */
    unit_price: string | null;
    is_active: boolean;
    /** RNCP and RS codes printed under the line (« RNCP38430 - Commis de cuisine »). */
    certifications: string[];
    /** Modules of the training; the catalogue duration is a hint of the form only. */
    modules: { id: string; title: string; duration_hours: string | null }[];
    /** Sessions the line may be for; planned: their planning is joined to the quote. */
    sessions: (Option & { starts_on: string; ends_on: string; planned: boolean })[];
}

// A type, not an interface: useForm needs an index-compatible shape.
export type QuoteLineInput = {
    training_id: string;
    /** The session the line is for (its dates are the line's), empty: none. */
    training_session_id: string;
    label: string;
    description: string;
    session_start_on: string;
    session_end_on: string;
    /** Hours typed for the quote, by module id (« 3,5 », empty: none). */
    module_hours: Record<string, string>;
    /** Ids of the modules not printed (their hours still count in the total). */
    hidden_modules: string[];
    quantity: string;
    unit: string;
    unit_price: string;
    discount_percent: string;
    vat_rate: string;
};

const FREE = 'free';
const NO_SESSION = 'none';

/** A stored decimal (« 3.00 », « 7.50 ») as typed (« 3 », « 7,5 »). */
export function decimalInput(value: string | null | undefined): string {
    if (value === null || value === undefined || value === '') return '';

    return value.includes('.') ? value.replace(/\.?0+$/, '').replace('.', ',') : value;
}

/** A stored line as the form edits it. */
export function lineInput(line: {
    training_id: string | null;
    training_session_id?: string | null;
    label: string;
    description: string | null;
    session_start_on?: string | null;
    session_end_on?: string | null;
    /** By module id; PHP sends an empty object as []. */
    module_hours?: Record<string, string> | string[] | null;
    hidden_modules?: string[] | null;
    quantity: string;
    unit: string;
    unit_price: string | null;
    discount_percent: string;
    vat_rate: string;
}): QuoteLineInput {
    const hours = line.module_hours && !Array.isArray(line.module_hours) ? line.module_hours : {};

    return {
        training_id: line.training_id ?? '',
        training_session_id: line.training_session_id ?? '',
        label: line.label,
        description: line.description ?? '',
        session_start_on: line.session_start_on ?? '',
        session_end_on: line.session_end_on ?? '',
        module_hours: Object.fromEntries(Object.entries(hours).map(([id, h]) => [id, decimalInput(h)])),
        hidden_modules: line.hidden_modules ?? [],
        quantity: decimalInput(line.quantity),
        unit: line.unit,
        unit_price: amountInput(line.unit_price),
        discount_percent: decimalInput(line.discount_percent),
        vat_rate: line.vat_rate,
    };
}

/**
 * A French typed decimal (« 12 500,00 », « 2,5 ») in hundredths, null when it
 * is not a positive number with two decimals at most (the server refuses it).
 */
function hundredths(value: string): bigint | null {
    const clean = value.replace(/[\s\u00A0\u202F€%]/g, '').replace(',', '.');
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(clean === '' ? '0' : clean);

    return match ? BigInt(match[1]) * 100n + BigInt((match[2] ?? '0').padEnd(2, '0')) : null;
}

/** Sum of the typed hours (« 5,5 h »), null when none is typed or one is invalid. */
export function hoursTotal(hours: Record<string, string>): string | null {
    const typed = Object.values(hours).filter((h) => h.trim() !== '');
    const values = typed.map(hundredths);
    if (typed.length === 0 || values.some((v) => v === null)) return null;
    const total = values.reduce<bigint>((sum, v) => sum + (v ?? 0n), 0n);

    return `${decimalInput(`${total / 100n}.${(total % 100n).toString().padStart(2, '0')}`) || '0'} h`;
}

/** Integer division rounded half up (non-negative operands). */
function divideHalfUp(numerator: bigint, divisor: bigint): bigint {
    return (numerator * 2n + divisor) / (divisor * 2n);
}

export interface TotalsPreview {
    lines: (bigint | null)[];
    vatByRate: { rate: string; base: bigint; vat: bigint }[];
    ht: bigint;
    vat: bigint;
    ttc: bigint;
}

/**
 * Preview of QuoteTotals (same integer rules: line HT rounded half up, VAT
 * per rate on the summed base). The server recomputes on save.
 */
export function previewTotals(lines: QuoteLineInput[], vatExempt: boolean): TotalsPreview {
    const bases = new Map<string, bigint>();
    let ht = 0n;
    const totals = lines.map((line) => {
        const q = hundredths(line.quantity);
        const p = hundredths(line.unit_price);
        const d = hundredths(line.discount_percent);
        if (q === null || p === null || d === null || d > 10000n) return null;
        const total = divideHalfUp(q * p * (10000n - d), 1_000_000n);
        const rate = vatExempt ? '0.00' : line.vat_rate;
        bases.set(rate, (bases.get(rate) ?? 0n) + total);
        ht += total;

        return total;
    });

    const vatByRate = [...bases.entries()]
        .sort(([a], [b]) => Number(b) - Number(a))
        .map(([rate, base]) => ({ rate, base, vat: divideHalfUp(base * (hundredths(rate) ?? 0n), 10000n) }));
    const vat = vatByRate.reduce((sum, r) => sum + r.vat, 0n);

    return { lines: totals, vatByRate, ht, vat, ttc: ht + vat };
}

/** Cents as « 12 500,00 € ». */
export function formatCentsBig(cents: bigint | null): string {
    if (cents === null) return '-';
    const euros = (cents / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '\u00A0');

    return `${euros},${(cents % 100n).toString().padStart(2, '0')} €`;
}

/** « 5.50 » → « 5,5 % ». */
export function rateLabel(rate: string): string {
    return `${decimalInput(rate) || '0'} %`;
}

export function emptyLine(vatRate: string): QuoteLineInput {
    return {
        training_id: '',
        training_session_id: '',
        label: '',
        description: '',
        session_start_on: '',
        session_end_on: '',
        module_hours: {},
        hidden_modules: [],
        quantity: '1',
        unit: 'stagiaire',
        unit_price: '',
        discount_percent: '0',
        vat_rate: vatRate,
    };
}

/**
 * Lines of the quote form: a training of the catalogue (or a free line),
 * label, quantity, unit, unit price HT, discount, VAT rate (hidden for an
 * exempt company: always 0 %), with the line totals previewed. A training
 * line lists its modules with the hours typed for this quote and a box to
 * print each of them or not.
 */
export function QuoteLinesField({
    lines,
    options,
    vatExempt,
    errors,
    onChange,
}: {
    lines: QuoteLineInput[];
    options: { training: QuoteTrainingOption[]; units: Option[]; vat_rates: Option[] };
    vatExempt: boolean;
    errors: Record<string, string | undefined>;
    onChange: (lines: QuoteLineInput[]) => void;
}) {
    const preview = previewTotals(lines, vatExempt);
    const set = (index: number, changes: Partial<QuoteLineInput>) => onChange(lines.map((l, i) => (i === index ? { ...l, ...changes } : l)));
    const move = (index: number, by: number) => {
        const next = [...lines];
        const [line] = next.splice(index, 1);
        next.splice(index + by, 0, line);
        onChange(next);
    };
    const pickTraining = (index: number, value: string) => {
        if (value === FREE) {
            set(index, { training_id: '', training_session_id: '', module_hours: {}, hidden_modules: [] });
            return;
        }
        const training = options.training.find((t) => t.value === value);
        set(index, {
            training_id: value,
            training_session_id: value === lines[index].training_id ? lines[index].training_session_id : '',
            module_hours: value === lines[index].training_id ? lines[index].module_hours : {},
            hidden_modules: value === lines[index].training_id ? lines[index].hidden_modules : [],
            label: training?.title ?? lines[index].label,
            unit_price: training?.unit_price ? amountInput(training.unit_price) : lines[index].unit_price,
        });
    };
    const pickSession = (index: number, value: string) => {
        const session = options.training.find((t) => t.value === lines[index].training_id)?.sessions.find((s) => s.value === value);
        set(index, session ? { training_session_id: value, session_start_on: session.starts_on, session_end_on: session.ends_on } : { training_session_id: '' });
    };
    const error = (index: number, field: keyof QuoteLineInput) => errors[`lines.${index}.${field}`];

    return (
        <fieldset className="grid gap-4 rounded-xl border p-4">
            <legend className="px-2 text-sm font-semibold">Lignes</legend>
            <InputError message={errors.lines} />

            {lines.map((line, index) => {
                const id = (field: string) => `lines-${index}-${field}`;
                const trainings = options.training.filter((t) => t.is_active || t.value === line.training_id);
                const training = options.training.find((t) => t.value === line.training_id);
                const modules = training?.modules ?? [];
                const printed = modules.filter((m) => !line.hidden_modules.includes(m.id)).length;
                const total = hoursTotal(line.module_hours);
                const sessions = training?.sessions ?? [];
                const session = sessions.find((s) => s.value === line.training_session_id);

                return (
                    <div key={index} className="grid gap-3 rounded-lg border p-3 md:grid-cols-6" aria-label={`Ligne ${index + 1}`} role="group">
                        <div className="grid gap-2 md:col-span-3">
                            <Label htmlFor={id('training')}>Formation du catalogue</Label>
                            <Select value={line.training_id || FREE} onValueChange={(v) => pickTraining(index, v)}>
                                <SelectTrigger id={id('training')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={FREE}>Ligne libre (frais, prestation…)</SelectItem>
                                    {trainings.map((t) => (
                                        <SelectItem key={t.value} value={t.value}>
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {training?.certifications.map((c) => (
                                <p key={c} className="text-muted-foreground text-xs">
                                    Imprimé sur le devis : {c}
                                </p>
                            ))}
                            <InputError message={error(index, 'training_id')} />
                        </div>
                        <div className="grid gap-2 md:col-span-3">
                            <Label htmlFor={id('label')}>Libellé *</Label>
                            <Input id={id('label')} value={line.label} maxLength={300} onChange={(e) => set(index, { label: e.target.value })} />
                            <InputError message={error(index, 'label')} />
                        </div>
                        <div className="grid gap-2 md:col-span-6">
                            <Label htmlFor={id('description')}>Description</Label>
                            <textarea
                                id={id('description')}
                                value={line.description}
                                maxLength={2000}
                                rows={2}
                                onChange={(e) => set(index, { description: e.target.value })}
                                className="border-input placeholder:text-muted-foreground focus-visible:ring-ring rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:outline-none"
                            />
                            <InputError message={error(index, 'description')} />
                        </div>
                        {training && (
                            <div className="grid gap-2 md:col-span-6">
                                <Label htmlFor={id('training_session_id')}>Session</Label>
                                <Select value={line.training_session_id || NO_SESSION} onValueChange={(v) => pickSession(index, v)}>
                                    <SelectTrigger id={id('training_session_id')} disabled={sessions.length === 0}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NO_SESSION}>
                                            {sessions.length === 0 ? 'Aucune session à venir pour cette formation' : 'Aucune session choisie'}
                                        </SelectItem>
                                        {sessions.map((s) => (
                                            <SelectItem key={s.value} value={s.value}>
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {session && (
                                    <p className="text-muted-foreground text-xs" role="status">
                                        {session.planned
                                            ? 'Le planning de cette session sera joint au devis.'
                                            : 'Cette session n’a pas encore de planning : rien ne sera joint tant que ses séances ne sont pas planifiées.'}
                                    </p>
                                )}
                                <InputError message={error(index, 'training_session_id')} />
                            </div>
                        )}
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor={id('session_start_on')}>Début de session</Label>
                            <Input
                                id={id('session_start_on')}
                                type="date"
                                value={line.session_start_on}
                                disabled={session !== undefined}
                                onChange={(e) => set(index, { session_start_on: e.target.value })}
                            />
                            <InputError message={error(index, 'session_start_on')} />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor={id('session_end_on')}>Fin de session</Label>
                            <Input
                                id={id('session_end_on')}
                                type="date"
                                value={line.session_end_on}
                                disabled={session !== undefined}
                                min={line.session_start_on || undefined}
                                onChange={(e) => set(index, { session_end_on: e.target.value })}
                            />
                            <InputError message={error(index, 'session_end_on')} />
                        </div>
                        <p className="text-muted-foreground self-end text-xs md:col-span-2">{session ? 'Dates de la session, imprimées sur le devis.' : 'Dates prévues, imprimées sur le devis (facultatives).'}</p>
                        {modules.length > 0 && (
                            <div className="grid gap-2 md:col-span-6" role="group" aria-label={`Modules de la ligne ${index + 1}`}>
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-sm font-semibold">Modules</span>
                                    <span className="text-muted-foreground text-xs" role="status">
                                        {printed} sur {modules.length} {printed > 1 ? 'affichés' : 'affiché'} sur le devis
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="ml-auto min-h-11"
                                        disabled={printed === modules.length}
                                        onClick={() => set(index, { hidden_modules: [] })}
                                    >
                                        Tout afficher
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="min-h-11"
                                        disabled={printed === 0}
                                        onClick={() => set(index, { hidden_modules: modules.map((m) => m.id) })}
                                    >
                                        Tout masquer
                                    </Button>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Décochez un module pour ne l'afficher ni dans le tableau du devis, ni dans le programme joint à la suite. Les
                                    heures, facultatives et propres à ce devis, comptent dans le total même pour un module masqué ; la quantité et le
                                    prix ne changent pas.
                                </p>
                                <ul className="grid gap-2">
                                    {modules.map((m) => (
                                        <li key={m.id} className="grid gap-1">
                                            <div className="flex flex-wrap items-center gap-3">
                                                <label className="flex min-h-11 w-full min-w-0 cursor-pointer items-center gap-3 text-sm sm:w-auto sm:flex-1">
                                                    <Checkbox
                                                        checked={!line.hidden_modules.includes(m.id)}
                                                        onCheckedChange={(v) =>
                                                            set(index, {
                                                                hidden_modules:
                                                                    v === true
                                                                        ? line.hidden_modules.filter((h) => h !== m.id)
                                                                        : [...line.hidden_modules, m.id],
                                                            })
                                                        }
                                                    />
                                                    <span className={line.hidden_modules.includes(m.id) ? 'text-muted-foreground' : undefined}>
                                                        {m.title}
                                                    </span>
                                                </label>
                                                {m.duration_hours && (
                                                    <span className="text-muted-foreground text-xs">
                                                        Catalogue : {decimalInput(m.duration_hours)} h
                                                    </span>
                                                )}
                                                <Input
                                                    id={id(`module-${m.id}`)}
                                                    inputMode="decimal"
                                                    className="w-24"
                                                    aria-label={`Heures : ${m.title}`}
                                                    value={line.module_hours[m.id] ?? ''}
                                                    onChange={(e) => set(index, { module_hours: { ...line.module_hours, [m.id]: e.target.value } })}
                                                />
                                                <span className="text-muted-foreground text-sm">h</span>
                                            </div>
                                            <InputError message={errors[`lines.${index}.module_hours.${m.id}`]} />
                                        </li>
                                    ))}
                                </ul>
                                {total && (
                                    <p className="text-sm font-semibold">
                                        {printed < modules.length ? 'Total de la formation' : 'Total'} : {total}
                                    </p>
                                )}
                                <InputError message={error(index, 'hidden_modules')} />
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor={id('quantity')}>Quantité *</Label>
                            <Input
                                id={id('quantity')}
                                inputMode="decimal"
                                value={line.quantity}
                                onChange={(e) => set(index, { quantity: e.target.value })}
                            />
                            <InputError message={error(index, 'quantity')} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={id('unit')}>Unité</Label>
                            <Select value={line.unit} onValueChange={(v) => set(index, { unit: v })}>
                                <SelectTrigger id={id('unit')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.units.map((u) => (
                                        <SelectItem key={u.value} value={u.value}>
                                            {u.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={error(index, 'unit')} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={id('unit_price')}>Prix unitaire HT (€) *</Label>
                            <Input
                                id={id('unit_price')}
                                inputMode="decimal"
                                value={line.unit_price}
                                placeholder="1 200,00"
                                onChange={(e) => set(index, { unit_price: e.target.value })}
                            />
                            <InputError message={error(index, 'unit_price')} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={id('discount_percent')}>Remise (%)</Label>
                            <Input
                                id={id('discount_percent')}
                                inputMode="decimal"
                                value={line.discount_percent}
                                onChange={(e) => set(index, { discount_percent: e.target.value })}
                            />
                            <InputError message={error(index, 'discount_percent')} />
                        </div>
                        {vatExempt ? (
                            <div className="grid gap-2">
                                <span className="text-sm font-medium">TVA</span>
                                <p className="text-sm">0 % (exonérée)</p>
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor={id('vat_rate')}>TVA</Label>
                                <Select value={line.vat_rate} onValueChange={(v) => set(index, { vat_rate: v })}>
                                    <SelectTrigger id={id('vat_rate')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.vat_rates.map((r) => (
                                            <SelectItem key={r.value} value={r.value}>
                                                {r.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={error(index, 'vat_rate')} />
                            </div>
                        )}
                        <div className="grid gap-2">
                            <span className="text-sm font-medium">Total HT</span>
                            <p className="text-sm tabular-nums">{formatCentsBig(preview.lines[index])}</p>
                        </div>
                        <div className="flex flex-wrap gap-1 md:col-span-6">
                            <Button type="button" variant="ghost" size="sm" disabled={index === 0} onClick={() => move(index, -1)}>
                                <ArrowUp className="h-4 w-4" />
                                Monter
                            </Button>
                            <Button type="button" variant="ghost" size="sm" disabled={index === lines.length - 1} onClick={() => move(index, 1)}>
                                <ArrowDown className="h-4 w-4" />
                                Descendre
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-destructive"
                                onClick={() => onChange(lines.filter((_, i) => i !== index))}
                            >
                                <Trash2 className="h-4 w-4" />
                                Retirer la ligne
                            </Button>
                        </div>
                    </div>
                );
            })}

            <div>
                <Button type="button" variant="outline" onClick={() => onChange([...lines, emptyLine(vatExempt ? '0.00' : '20.00')])}>
                    <Plus className="h-4 w-4" />
                    Ajouter une ligne
                </Button>
            </div>

            <dl className="ml-auto grid w-full max-w-sm gap-1 text-sm">
                <div className="flex justify-between">
                    <dt>Total HT</dt>
                    <dd className="tabular-nums">{formatCentsBig(preview.ht)}</dd>
                </div>
                {preview.vatByRate.map((r) => (
                    <div key={r.rate} className="text-muted-foreground flex justify-between">
                        <dt>
                            TVA {rateLabel(r.rate)} sur {formatCentsBig(r.base)}
                        </dt>
                        <dd className="tabular-nums">{formatCentsBig(r.vat)}</dd>
                    </div>
                ))}
                <div className="flex justify-between font-semibold">
                    <dt>Total TTC</dt>
                    <dd className="tabular-nums">{formatCentsBig(preview.ttc)}</dd>
                </div>
                <p className="text-muted-foreground text-xs">Montants recalculés à l'enregistrement.</p>
            </dl>
        </fieldset>
    );
}
