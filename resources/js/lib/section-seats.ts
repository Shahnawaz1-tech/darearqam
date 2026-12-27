/** The rules of the server for a free seat, for the forms: see StudentPlacementCapacity. */

type Section = {
    id: number;
    class_id: number;
    branch_id: number | null;
    capacity: number | null;
    active_students_count: number;
};

/** Null: no limit. */
export function seatsLeft(
    place: Pick<Section, 'capacity' | 'active_students_count'>,
): number | null {
    return place.capacity === null
        ? null
        : Math.max(0, place.capacity - place.active_students_count);
}

/** The sections of a class that a student of this branch can join. */
export function sectionsOf<T extends Section>(
    sections: T[],
    classId: string,
    branchId: string,
): T[] {
    return sections.filter(
        (section) =>
            String(section.class_id) === classId &&
            (section.branch_id === null ||
                String(section.branch_id) === branchId),
    );
}

/** The first section with room: A, and B once A is full. Empty when none has. */
export function nextSection(
    sections: Section[],
    classId: string,
    branchId: string,
): string {
    const free = sectionsOf(sections, classId, branchId).find(
        (section) => seatsLeft(section) !== 0,
    );

    return free ? String(free.id) : '';
}
