import { Fragment } from 'react';

// Render the simple headings and emphasis used in website editor text as text nodes.
function inline(text: string) {
    return text.split(/(\*\*[^*]+\*\*)/g).map((part, index) =>
        part.startsWith('**') && part.endsWith('**') ? (
            <strong key={index}>{part.slice(2, -2)}</strong>
        ) : (
            <Fragment key={index}>{part.replace(/\*\*/g, '')}</Fragment>
        ),
    );
}

export default function PublicText({ text, className = '' }: { text: string; className?: string }) {
    return (
        <div dir="auto" className={`public-prose space-y-3 ${className}`}>
            {text.split(/\n+/).map((line) => line.trim()).filter(Boolean).map((line, index) => {
                const heading = line.match(/^#{1,6}\s*(.+)$/);
                return heading ? (
                    <h3 key={index} dir="auto" className="font-bold text-forest">{inline(heading[1])}</h3>
                ) : (
                    <p key={index} dir="auto">{inline(line)}</p>
                );
            })}
        </div>
    );
}
