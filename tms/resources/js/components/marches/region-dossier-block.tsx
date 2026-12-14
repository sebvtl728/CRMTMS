import { RegionEntryFormDialog } from '@/components/marches/region-entry-form-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useState } from 'react';

interface RegionEnrolment {
    enrolment_id: string;
    name: string;
    complete: boolean;
    missing: number;
}

/** The state of a Région form, as a badge. */
export function RegionStateBadge({ complete, missing }: { complete: boolean; missing: number }) {
    return complete ? (
        <Badge variant="secondary">Fiche Région complète</Badge>
    ) : (
        <Badge variant="outline">
            {missing} champ{missing > 1 ? 's' : ''} manquant{missing > 1 ? 's' : ''}
        </Badge>
    );
}

/** « Fiche Région » of a dossier: each trainee of a Région lot, the state of her form and a button opening it. */
export function RegionDossierBlock({
    dossier_id,
    enrolments,
    can_update,
}: {
    dossier_id: string;
    enrolments: RegionEnrolment[];
    can_update: boolean;
}) {
    const [opened, setOpened] = useState<RegionEnrolment | null>(null);

    return (
        <div className="grid gap-2">
            {enrolments.map((e) => (
                <div key={e.enrolment_id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span className="font-medium">{e.name}</span>
                    <span className="flex items-center gap-2">
                        <RegionStateBadge complete={e.complete} missing={e.missing} />
                        <Button type="button" size="sm" variant="outline" onClick={() => setOpened(e)}>
                            {can_update ? 'Compléter' : 'Voir'}
                        </Button>
                    </span>
                </div>
            ))}
            {opened && (
                <RegionEntryFormDialog
                    dossierId={dossier_id}
                    enrolmentId={opened.enrolment_id}
                    name={opened.name}
                    open
                    onClose={() => setOpened(null)}
                />
            )}
        </div>
    );
}
