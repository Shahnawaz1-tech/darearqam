import { useSeatLabel } from '@/components/academics/place-fields';
import type { SectionOption } from '@/components/admin/admission-form-data';
import { seatsLeft } from '@/lib/section-seats';

/** Sections with their free seats. A full one cannot be chosen, except by a student who sits there. */
export function SectionOptions({
    sections,
    ownId,
}: {
    sections: SectionOption[];
    ownId?: string;
}) {
    const label = useSeatLabel();

    return sections.map((section) => {
        const seats = seatsLeft(section);

        return (
            <option
                key={section.id}
                value={section.id}
                disabled={seats === 0 && String(section.id) !== ownId}
            >
                {label({ name: section.name, seats })}
            </option>
        );
    });
}
