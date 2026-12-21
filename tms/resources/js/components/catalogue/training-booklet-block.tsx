import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Link, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';

export interface TrainingBookletCard {
    kind: 'alternance' | 'centre';
    label: string;
    name: string;
    why: string;
    chosen: string | null;
    enabled: boolean | null;
    options: { id: string; name: string }[];
    preview_href: string | null;
    edit_href: string | null;
}

export interface TrainingBookletData {
    can_edit: boolean;
    cards: TrainingBookletCard[];
    urls: { choose: string; personalise: string; others: string };
}

/** The value of the « Changer » list that takes the choice of the training back. */
const INHERITED = 'herite';

/** « Livret » block of the training page: one card per kind, the booklet that serves and why. */
export default function TrainingBookletBlock({ title, data }: { title: string; data: TrainingBookletData }) {
    const [busy, setBusy] = useState(false);
    const post = (url: string, body: Record<string, string | boolean | null>) =>
        router.post(url, body, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <section aria-label={title} className="grid gap-3 rounded-xl border p-4">
            <h2 className="text-xl font-semibold">{title}</h2>
            <div className="grid gap-3 md:grid-cols-2">
                {data.cards.map((c) => (
                    <div key={c.kind} className="grid content-start gap-3 rounded-lg border p-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3 className="font-semibold">{c.label}</h3>
                            {c.enabled === null ? (
                                <span className="text-muted-foreground text-sm">Toujours, dès le contrat</span>
                            ) : (
                                <label className="flex min-h-11 items-center gap-2 text-sm">
                                    <Switch
                                        checked={c.enabled}
                                        disabled={!data.can_edit || busy}
                                        onCheckedChange={(on) => post(data.urls.others, { enabled: on })}
                                    />
                                    {c.enabled ? 'Oui' : 'Non'}
                                </label>
                            )}
                        </div>
                        {c.enabled === false ? (
                            <p className="text-muted-foreground text-sm">Pas de livret pour les stagiaires hors alternance de cette formation.</p>
                        ) : null}
                        <div className={c.enabled === false ? 'text-muted-foreground grid gap-1' : 'grid gap-1'}>
                            {c.edit_href ? (
                                <Link href={c.edit_href} className="text-primary hover:underline">
                                    {c.name}
                                </Link>
                            ) : (
                                <span>{c.name}</span>
                            )}
                            <span className="text-muted-foreground text-sm">{c.why}</span>
                        </div>
                        {data.can_edit ? (
                            <div className="flex flex-wrap items-center gap-2">
                                {c.preview_href ? (
                                    <Button asChild variant="outline" size="sm" className="min-h-11">
                                        <a href={c.preview_href} target="_blank" rel="noreferrer">
                                            <FileText />
                                            Aperçu PDF
                                        </a>
                                    </Button>
                                ) : null}
                                <Select
                                    value={c.chosen ?? INHERITED}
                                    disabled={busy}
                                    onValueChange={(v) => post(data.urls.choose, { kind: c.kind, template_id: v === INHERITED ? null : v })}
                                >
                                    <SelectTrigger className="min-h-11 w-56 max-w-full" aria-label={`Changer le livret : ${c.label}`}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={INHERITED}>Livret du DAS, sinon par défaut</SelectItem>
                                        {c.options.map((o) => (
                                            <SelectItem key={o.id} value={o.id}>
                                                {o.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={busy}
                                    onClick={() => post(data.urls.personalise, { kind: c.kind })}
                                >
                                    Personnaliser
                                </Button>
                            </div>
                        ) : null}
                    </div>
                ))}
            </div>
        </section>
    );
}
