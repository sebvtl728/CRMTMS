import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { FichePicker } from '@/components/sessions/fiche-picker';
import { Button } from '@/components/ui/button';
import { Trash2 } from 'lucide-react';

/** A member of a groupement as the forms edit it (the organisme itself is not one: its role is apart). */
export type GroupMember = {
    organisation_id: string;
    label: string;
    role_id: string;
    share: string | null;
};

/** Search of the entreprises of the CRM for a groupement. */
export const ORGANISATION_SEARCH_URL = '/marches/organisations/search';

/**
 * The other members of a groupement (co-contractors, subcontractors…), each
 * with its role and share (%). Errors keyed as the server gives them
 * (« members », « members.0.share »…).
 */
export function GroupMembersEditor({
    members,
    roles,
    onChange,
    errors,
}: {
    members: GroupMember[];
    roles: Option[];
    onChange: (members: GroupMember[]) => void;
    errors: Record<string, string | undefined>;
}) {
    const set = (i: number, patch: Partial<GroupMember>) => onChange(members.map((m, j) => (j === i ? { ...m, ...patch } : m)));
    const memberRole = roles.find((r) => /co-?traitant/i.test(r.label))?.value ?? roles[0]?.value ?? '';

    return (
        <div className="grid gap-3">
            {members.map((m, i) => (
                <div key={i} className="grid items-end gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                    <div className="grid gap-1">
                        <span className="text-sm">Membre</span>
                        <FichePicker
                            id={`member-${i}`}
                            kind="organisation"
                            searchUrl={ORGANISATION_SEARCH_URL}
                            value={m.organisation_id ? { id: m.organisation_id, label: m.label } : null}
                            onPick={(p) => set(i, { organisation_id: p?.id ?? '', label: p?.label ?? '' })}
                            placeholder="Rechercher une entreprise"
                        />
                        {errors[`members.${i}.organisation_id`] && (
                            <p className="text-destructive text-sm">{errors[`members.${i}.organisation_id`]}</p>
                        )}
                    </div>
                    <Choice
                        id={`member-role-${i}`}
                        label="Rôle"
                        value={m.role_id}
                        options={roles}
                        onChange={(v) => set(i, { role_id: v })}
                        error={errors[`members.${i}.role_id`]}
                    />
                    <Field
                        id={`member-share-${i}`}
                        label="Part (%)"
                        value={m.share ?? ''}
                        onChange={(v) => set(i, { share: v })}
                        error={errors[`members.${i}.share`]}
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Retirer ce membre"
                        onClick={() => onChange(members.filter((_, j) => j !== i))}
                    >
                        <Trash2 className="h-4 w-4" />
                    </Button>
                </div>
            ))}
            {errors.members && <p className="text-destructive text-sm">{errors.members}</p>}
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onChange([...members, { organisation_id: '', label: '', role_id: memberRole, share: null }])}
                >
                    Ajouter un membre
                </Button>
            </div>
        </div>
    );
}
