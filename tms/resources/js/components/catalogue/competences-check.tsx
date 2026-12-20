import { Button } from '@/components/ui/button';
import { sendJson } from '@/lib/sessions';
import { useState } from 'react';

interface Preview {
    activities: number;
    competences: number;
    skills: number;
    duplicates: { line: number; first: number; text: string }[];
}

/** « Vérifier la grille »: what the pasted text holds, before saving the training. */
export default function CompetencesCheck({ text }: { text: string }) {
    const [result, setResult] = useState<{ text: string; preview: Preview | null; error: string | null } | null>(null);
    const [busy, setBusy] = useState(false);

    const check = async () => {
        setBusy(true);
        const answer = await sendJson<Preview>('POST', route('catalogue.competences.preview'), { competences_text: text });
        setResult({ text, preview: answer.data, error: answer.errors.competences_text ?? answer.message });
        setBusy(false);
    };
    // A result no longer speaks for a text typed since.
    const shown = result?.text === text ? result : null;

    return (
        <div className="grid gap-2 text-sm">
            <div>
                <Button type="button" variant="outline" size="sm" disabled={busy || text.trim() === ''} onClick={check}>
                    Vérifier la grille
                </Button>
            </div>
            {shown?.error && <p className="text-destructive">{shown.error}</p>}
            {shown?.preview && (
                <p>
                    Activités types : {shown.preview.activities} · Compétences : {shown.preview.competences} · Savoir-faire : {shown.preview.skills}
                </p>
            )}
            {shown?.preview && shown.preview.duplicates.length > 0 && (
                <ul className="text-muted-foreground list-disc pl-5">
                    {shown.preview.duplicates.map((d) => (
                        <li key={d.line}>
                            Ligne {d.line} : « {d.text} » déjà saisi ligne {d.first}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
