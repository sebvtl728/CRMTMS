export interface LotOrientation {
    prescribers: { id: string | null; label: string; oriented: number; entered: number; exited: number }[];
    exits: { at_exit: Record<string, number>; at_six_months: Record<string, number> };
}

/** The families of the exit situations (meta.family of the list), in this order. */
const FAMILIES: [string, string][] = [
    ['employment', 'Emploi'],
    ['training', 'Formation'],
    ['seeking', "Recherche d'emploi"],
    ['other', 'Autre'],
    ['none', 'Non renseignée'],
];

function ExitsLine({ label, counts }: { label: string; counts: Record<string, number> }) {
    const total = Object.values(counts).reduce((a, b) => a + b, 0);

    return (
        <p className="text-sm">
            <span className="text-muted-foreground">{label} : </span>
            {total === 0
                ? 'aucune'
                : FAMILIES.filter(([key]) => (counts[key] ?? 0) > 0)
                      .map(([key, name]) => `${name} ${counts[key]}`)
                      .join(' · ')}
        </p>
    );
}

/** « Prescripteurs » of a lot (Marchés M5): oriented, entered and exited trainees, then the exits per situation. */
export function LotOrientationSection({ lotNumber, orientation }: { lotNumber: string; orientation: LotOrientation }) {
    return (
        <section className="grid gap-2 border-t pt-4" aria-label={`Prescripteurs du lot ${lotNumber}`}>
            <h4 className="text-sm font-semibold">Prescripteurs</h4>
            {orientation.prescribers.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucun stagiaire financé par le lot.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="py-2 pr-3 font-semibold">Prescripteur</th>
                                <th className="py-2 pr-3 text-right font-semibold">Orientés</th>
                                <th className="py-2 pr-3 text-right font-semibold">Entrés</th>
                                <th className="py-2 pr-3 text-right font-semibold">Sortis</th>
                            </tr>
                        </thead>
                        <tbody>
                            {orientation.prescribers.map((p) => (
                                <tr key={p.id ?? 'none'} className="border-t">
                                    <td className={`py-2 pr-3 ${p.id === null ? 'text-muted-foreground' : ''}`}>{p.label}</td>
                                    <td className="py-2 pr-3 text-right tabular-nums">{p.oriented}</td>
                                    <td className="py-2 pr-3 text-right tabular-nums">{p.entered}</td>
                                    <td className="py-2 pr-3 text-right tabular-nums">{p.exited}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <ExitsLine label="Sorties, situation à la sortie" counts={orientation.exits.at_exit} />
            <ExitsLine label="Situation à 6 mois" counts={orientation.exits.at_six_months} />
        </section>
    );
}
