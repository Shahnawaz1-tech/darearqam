import roles from '../Fixtures/navigation.json';
import type { Permission } from '@/types';

/**
 * What each role may do and the menu it should see. MenuLinksTest.php checks
 * the same file against the server: the permissions are the real ones, and
 * every link opens for that role.
 */
export type Role = keyof typeof roles;

export const ROLES = Object.keys(roles) as Role[];

export const menuOf = (role: Role): Record<string, string[]> =>
    roles[role].menu;

export const can = (role: Role): Partial<Record<Permission, boolean>> =>
    Object.fromEntries(roles[role].can.map((name) => [name, true]));
