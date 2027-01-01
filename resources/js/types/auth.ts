export type Role = 'admin' | 'committee' | 'coach' | 'player';
export type User = {
    id: number;
    name: string;
    username: string;
    student_key?: string | null;
    role: Role;
    must_change_password: boolean;
};
export type Auth = { user: User | null };
