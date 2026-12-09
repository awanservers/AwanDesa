export type Tema = 'light' | 'dark';

export interface Pengguna {
    id: number;
    name: string;
    email: string;
    tema: Tema;
}

/** Props bersama dari HandleInertiaRequests. */
export interface PropsBersama {
    auth: {
        user: Pengguna | null;
    };
    [key: string]: unknown;
}
