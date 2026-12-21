import InputError from '@/components/input-error';
import { pickOnEnter, SearchHint } from '@/components/sessions/search-hits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Option } from '@/lib/crm';
import { Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Hit {
    id: string;
    label: string;
    name: string;
}

/**
 * The people trained under the quote (printed below its subject): the
 * interlocuteurs of the account in one click, anyone else of the CRM by search.
 */
export function QuoteBeneficiaries({
    value,
    contacts,
    error,
    onChange,
}: {
    value: Option[];
    contacts: Option[];
    error?: string;
    onChange: (people: Option[]) => void;
}) {
    const [term, setTerm] = useState('');
    const [hits, setHits] = useState<Hit[]>([]);
    const [searched, setSearched] = useState(false);

    useEffect(() => {
        setSearched(false);
        if (term.trim().length < 2) {
            setHits([]);
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(route('crm.people.search', { q: term.trim() }), { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((r) => (r.ok ? r.json() : null))
                .then((json) => {
                    const people = (json?.people ?? []) as { id: string; name: string; organisations: string[] }[];
                    setSearched(true);
                    setHits(people.map((p) => ({ id: p.id, name: p.name, label: [p.name, ...p.organisations].join(' · ') })));
                })
                .catch(() => undefined);
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [term]);

    const chosen = (id: string) => value.some((p) => p.value === id);
    const add = (person: Option) => {
        if (!chosen(person.value)) onChange([...value, person]);
        setTerm('');
    };
    const available = hits.filter((h) => !chosen(h.id));
    const suggestions = contacts.filter((c) => !chosen(c.value)).slice(0, 8);

    return (
        <div className="grid gap-2 md:col-span-2">
            <Label htmlFor="beneficiary_search">Bénéficiaires</Label>
            <p className="text-muted-foreground text-xs">
                Personnes formées, imprimées sous l'objet du devis (facultatif). À ne pas confondre avec le destinataire.
            </p>
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {value.map((p) => (
                        <li key={p.value} className="flex min-h-11 items-center gap-1 rounded-md border pl-3 text-sm">
                            {p.label}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                aria-label={`Retirer ${p.label}`}
                                onClick={() => onChange(value.filter((v) => v.value !== p.value))}
                            >
                                <X className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <Input
                id="beneficiary_search"
                type="search"
                value={term}
                placeholder="Rechercher une personne"
                onChange={(e) => setTerm(e.target.value)}
                onKeyDown={(e) =>
                    pickOnEnter(
                        e,
                        term,
                        available,
                        (h) => h.name,
                        (h) => add({ value: h.id, label: h.name }),
                    )
                }
            />
            {available.length > 0 && (
                <ul className="grid gap-1 rounded-md border p-1 text-sm">
                    {available.map((h) => (
                        <li key={h.id}>
                            <button
                                type="button"
                                className="hover:bg-muted min-h-11 w-full rounded px-2 text-left"
                                onClick={() => add({ value: h.id, label: h.name })}
                            >
                                {h.label}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <SearchHint term={term} count={hits.length} searched={searched} />
            {suggestions.length > 0 && (
                <div className="flex flex-wrap gap-2" role="group" aria-label="Interlocuteurs du compte">
                    {suggestions.map((c) => (
                        <Button key={c.value} type="button" variant="outline" className="min-h-11" onClick={() => add(c)}>
                            <Plus className="size-4" />
                            {c.label}
                        </Button>
                    ))}
                </div>
            )}
            <InputError message={error} />
        </div>
    );
}
