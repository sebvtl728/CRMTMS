import { FilterSelect } from '@/components/crm/filter-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Option } from '@/lib/crm';
import { useEffect, useRef, useState } from 'react';

/** Criterion offered once its export column is ticked. */
export type ColumnFilter =
    | { kind: 'text'; key: string; placeholder?: string; maxLength?: number }
    | { kind: 'reference'; key: string }
    | { kind: 'date'; from: string; to: string };

type Values = Record<string, string | boolean | null | undefined>;

/** Filter keys of a column criterion (two for a period). */
export function columnFilterKeys(filter: ColumnFilter): string[] {
    return filter.kind === 'date' ? [filter.from, filter.to] : [filter.key];
}

/** Columns whose criterion is shown: ticked, or still holding a value (saved filter, shared link). */
export function shownColumnFilters(spec: Record<string, ColumnFilter>, selected: string[], values: Values): string[] {
    return Object.keys(spec).filter((column) => selected.includes(column) || columnFilterKeys(spec[column]).some((k) => Boolean(values[k])));
}

/** Text criterion committed 300 ms after the last keystroke. */
function DebouncedText({
    id,
    label,
    value,
    placeholder,
    maxLength,
    onCommit,
}: {
    id: string;
    label: string;
    value: string;
    placeholder?: string;
    maxLength?: number;
    onCommit: (value: string | null) => void;
}) {
    const [text, setText] = useState(value);
    const typed = useRef(false);

    // A reset or a saved filter changes the value from outside.
    useEffect(() => {
        if (!typed.current) setText(value);
    }, [value]);

    useEffect(() => {
        if (!typed.current) return;
        const timer = setTimeout(() => {
            typed.current = false;
            if (text.trim() !== value) onCommit(text.trim() || null);
        }, 300);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [text]);

    return (
        <div className="grid gap-1">
            <Label htmlFor={id} className="text-xs">
                {label}
            </Label>
            <Input
                id={id}
                type="search"
                value={text}
                placeholder={placeholder ?? 'Contient…'}
                maxLength={maxLength ?? 100}
                onChange={(e) => {
                    typed.current = true;
                    setText(e.target.value);
                }}
            />
        </div>
    );
}

/**
 * Criteria of the ticked export columns, below the fixed filters of a list.
 * Each one sends its key to the server like any other filter.
 */
export function ColumnFilters({
    spec,
    columns,
    labels,
    values,
    options,
    onChange,
}: {
    spec: Record<string, ColumnFilter>;
    columns: string[];
    labels: Option[];
    values: Values;
    options: Record<string, Option[]>;
    onChange: (changes: Record<string, string | null>) => void;
}) {
    if (columns.length === 0) return null;
    const label = (column: string) => labels.find((o) => o.value === column)?.label ?? column;
    const str = (key: string) => (typeof values[key] === 'string' ? (values[key] as string) : '');

    return (
        <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2 lg:col-span-4 lg:grid-cols-4" aria-label="Critères des colonnes cochées" role="group">
            <p className="text-muted-foreground text-xs sm:col-span-2 lg:col-span-4">Critères des colonnes cochées</p>
            {columns.map((column) => {
                const filter = spec[column];
                if (filter.kind === 'reference') {
                    return (
                        <FilterSelect
                            key={column}
                            label={label(column)}
                            value={str(filter.key) || null}
                            options={options[filter.key] ?? []}
                            onChange={(v) => onChange({ [filter.key]: v })}
                        />
                    );
                }
                if (filter.kind === 'date') {
                    return (
                        <div key={column} className="grid gap-1 sm:col-span-2">
                            <span className="text-xs font-medium">{label(column)}</span>
                            <div className="flex items-center gap-2">
                                <Label htmlFor={`f-${filter.from}`} className="text-muted-foreground text-xs font-normal">
                                    du
                                </Label>
                                <Input
                                    id={`f-${filter.from}`}
                                    aria-label={`${label(column)}, du`}
                                    type="date"
                                    value={str(filter.from)}
                                    onChange={(e) => onChange({ [filter.from]: e.target.value || null })}
                                />
                                <Label htmlFor={`f-${filter.to}`} className="text-muted-foreground text-xs font-normal">
                                    au
                                </Label>
                                <Input
                                    id={`f-${filter.to}`}
                                    aria-label={`${label(column)}, au`}
                                    type="date"
                                    value={str(filter.to)}
                                    onChange={(e) => onChange({ [filter.to]: e.target.value || null })}
                                />
                            </div>
                        </div>
                    );
                }

                return (
                    <DebouncedText
                        key={column}
                        id={`f-${filter.key}`}
                        label={label(column)}
                        value={str(filter.key)}
                        placeholder={filter.placeholder}
                        maxLength={filter.maxLength}
                        onCommit={(v) => onChange({ [filter.key]: v })}
                    />
                );
            })}
        </div>
    );
}
