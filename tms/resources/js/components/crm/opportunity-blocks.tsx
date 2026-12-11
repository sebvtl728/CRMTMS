import { TenderBlock, TenderConvert } from '@/components/marches/tender-block';
import { type ComponentType } from 'react';

/** A block another module adds to an opportunity page (Crm\Public\OpportunityBlocks). */
export interface OpportunityBlock {
    key: string;
    title: string;
    component: string;
    props: Record<string, unknown>;
}

// The components a module may name, by key.
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const COMPONENTS: Record<string, ComponentType<any>> = {
    'marches.tender': TenderBlock,
    'marches.tender-convert': TenderConvert,
};

/** The blocks of the opportunity page, each in its card under its title. */
export function OpportunityBlocks({ blocks }: { blocks: OpportunityBlock[] }) {
    return (
        <>
            {blocks.map((block) => {
                const Component = COMPONENTS[block.component];
                return Component ? (
                    <section key={block.key} aria-label={block.title} className="rounded-xl border p-4 lg:col-span-2">
                        <h2 className="mb-3 text-sm font-semibold">{block.title}</h2>
                        <Component {...block.props} />
                    </section>
                ) : null;
            })}
        </>
    );
}
