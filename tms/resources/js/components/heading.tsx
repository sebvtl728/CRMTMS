export default function Heading({ title, description }: { title: string; description?: string }) {
    return (
        <>
            <div className="mb-6 space-y-1">
                <h2 className="text-3xl font-semibold">{title}</h2>
                {description && <p className="text-muted-foreground">{description}</p>}
            </div>
        </>
    );
}
