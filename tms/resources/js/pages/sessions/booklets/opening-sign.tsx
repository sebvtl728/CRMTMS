import InputError from '@/components/input-error';
import { OpeningDocuments, type OpeningDocument } from '@/components/sessions/opening-documents';
import { OFFLINE, SignInTurn, type Waiting } from '@/components/sessions/sign-in-turn';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { sendJson } from '@/lib/sessions';
import { LoaderCircle, PenLine } from 'lucide-react';
import { useState } from 'react';

interface Reading {
    documents: OpeningDocument[];
    hash: string;
}

interface Props {
    session: { id: string; label: string };
    waiting: Waiting[];
}

/** « Faire signer à la suite » the opening of the booklets of a group. */
export default function SignOpeningInTurn({ session, waiting }: Props) {
    /** Why the documents are to be read again: kept here, the form starts afresh with the new texts. */
    const [changed, setChanged] = useState<string | null>(null);

    return (
        <SignInTurn<Reading>
            title="Signer l'ouverture du livret"
            subtitle={session.label}
            waiting={waiting}
            load={(p) => sendJson<Reading>('GET', route('sessions.booklets.group-opening.documents', [session.id, p.dossier_id, p.person_id]))}
            thanksLabel="Merci, vos documents sont signés."
            doneLabel={(n) => (n === 1 ? '1 livret signé.' : `${n} livrets signés.`)}
            back={{ href: route('sessions.booklets.group-opening', [session.id]), label: "Retour à l'ouverture du groupe" }}
        >
            {({ person, data, reread, next }) => (
                <Documents
                    // The texts changed meanwhile: read and ticked again.
                    key={`${person.dossier_id}-${person.person_id}-${data.hash}`}
                    person={person}
                    data={data}
                    url={route('sessions.booklets.group-opening.sign', [session.id, person.dossier_id, person.person_id])}
                    changed={changed}
                    onChanged={async (message) => {
                        setChanged(message);
                        await reread();
                    }}
                    onNext={(signed) => {
                        setChanged(null);
                        next(signed);
                    }}
                />
            )}
        </SignInTurn>
    );
}

function Documents({
    person,
    data,
    url,
    changed,
    onChanged,
    onNext,
}: {
    person: Waiting;
    data: Reading;
    url: string;
    changed: string | null;
    onChanged: (message: string | null) => Promise<void>;
    onNext: (signed: boolean) => void;
}) {
    const [approved, setApproved] = useState<string[]>([]);
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const allRead = approved.length === data.documents.length;

    const sign = async () => {
        setBusy(true);
        try {
            const answer = await sendJson('POST', url, { approved, hash: data.hash, drawing });
            if (answer.ok) {
                onNext(true);

                return;
            }
            if (answer.status === 409) await onChanged(answer.message);
            else setErrors({ ...answer.errors, general: Object.keys(answer.errors).length > 0 ? undefined : (answer.message ?? undefined) });
        } catch {
            setErrors({ general: OFFLINE });
        }
        setBusy(false);
    };

    return (
        <>
            <h2 className="text-lg font-semibold">{person.name}</h2>
            <p className="text-muted-foreground text-sm">Lisez chaque document et cochez-le, puis signez une seule fois.</p>
            <InputError message={changed ?? undefined} />
            <OpeningDocuments prefix="document" documents={data.documents} approved={approved} onApproved={setApproved} />
            <section className="flex flex-col gap-3 rounded-md border p-4">
                <h3 className="font-semibold">Signer</h3>
                <SignaturePad id="drawing" onChange={setDrawing} invalid={!!errors.drawing} />
                <InputError message={errors.approved ?? errors.drawing ?? errors.general} />
                {!allRead && (
                    <p className="text-muted-foreground text-sm">
                        Documents cochés : {approved.length} sur {data.documents.length}.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button className="h-11" disabled={busy || drawing === '' || !allRead} onClick={() => void sign()}>
                        {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <PenLine className="h-4 w-4" />}
                        Signer mes documents
                    </Button>
                    <Button className="h-11" variant="outline" disabled={busy} onClick={() => onNext(false)}>
                        Pas maintenant
                    </Button>
                </div>
            </section>
        </>
    );
}
