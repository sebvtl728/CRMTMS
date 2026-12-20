import { Checkbox } from '@/components/ui/checkbox';
import { FileText } from 'lucide-react';

export interface OpeningDocument {
    id: string;
    type: string;
    title: string;
    blocks: { kind: string; lines: string[] }[];
    /** An annex: the PDF to read. */
    url: string | null;
}

/** The documents a signer reads, each with its « J'ai lu et j'approuve » box (public page and centre's screen). */
export function OpeningDocuments({
    prefix,
    documents,
    approved,
    onApproved,
}: {
    prefix: string;
    documents: OpeningDocument[];
    approved: string[];
    onApproved: (ids: string[]) => void;
}) {
    return (
        <div className="flex flex-col gap-4">
            {documents.map((d) => (
                <section key={d.id} className="flex flex-col gap-3 rounded-md border p-4" aria-labelledby={`${prefix}-${d.id}-title`}>
                    <h3 id={`${prefix}-${d.id}-title`} className="font-semibold">
                        {d.title}
                    </h3>
                    {d.url ? (
                        <a href={d.url} target="_blank" rel="noreferrer" className="text-primary flex items-center gap-2 text-sm underline">
                            <FileText className="h-4 w-4" />
                            Ouvrir le document (PDF)
                        </a>
                    ) : (
                        <div className="flex max-h-96 flex-col gap-3 overflow-y-auto text-sm" tabIndex={0}>
                            {d.blocks.map((b, i) =>
                                b.kind === 'title' ? (
                                    <h4 key={i} className="font-semibold">
                                        {b.lines[0]}
                                    </h4>
                                ) : b.kind === 'list' ? (
                                    <ul key={i} className="list-disc pl-5">
                                        {b.lines.map((line, j) => (
                                            <li key={j}>{line}</li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p key={i} className="whitespace-pre-line">
                                        {b.lines.join('\n')}
                                    </p>
                                ),
                            )}
                        </div>
                    )}
                    <div className="flex items-center gap-2 border-t pt-3">
                        <Checkbox
                            id={`${prefix}-${d.id}`}
                            checked={approved.includes(d.id)}
                            onCheckedChange={(on) => onApproved(on === true ? [...approved, d.id] : approved.filter((id) => id !== d.id))}
                        />
                        <label htmlFor={`${prefix}-${d.id}`} className="text-sm">
                            J'ai lu et j'approuve « {d.title} »
                        </label>
                    </div>
                </section>
            ))}
        </div>
    );
}
