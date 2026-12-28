import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { answered } from './here';

export interface Job {
    id: number;
    kind: string;
    status: 'running' | 'done' | 'failed' | 'cancelled';
    step: string;
    note: string | null;
    about: { name?: string; tag?: string; left?: number; modes?: string[] };
    area: string;
    /** When the game stops, in seconds. */
    until: number | null;
    cancellable: boolean;
    at: string;
    percent: number | null;
}
export interface Change {
    id: number;
    kind: string;
    area: string;
    about: { name?: string; tag?: string; count?: number; of?: string };
    at: string;
    by: string | null;
    undone: boolean;
    off: boolean;
}
export interface Overview {
    state: string;
    reads: boolean;
    job: Job | null;
    most: number | null;
    memory: { now: number; limit: number };
    up: number;
    look: { map: string | null; name: string | null; humans: number | null; bots: number | null; most: number | null } | null;
    map: string | null;
    mode: string | null;
    tickrate: number | null;
    address: string | null;
    next: number | null;
    version: string | null;
    problems: { word: string; level: 'bad' | 'note'; to: string | null; name: string }[];
    changes: Change[];
}
export interface Errors {
    groups: { kind: 'addon' | 'mode' | 'workshop' | 'unknown'; name: string; count: number; more: number; errors: { file: string; line: number; words: string; why: string | null; count: number }[] }[];
    logged: boolean;
}
export interface Mode {
    name: string;
    title: string;
    from: string | null;
    stock: boolean;
}
export interface Arrival {
    name: string;
    size: number;
    changed: string;
}
export interface Maps {
    state: string;
    maps: { name: string; from: string | null; kind: 'stock' | 'own' | 'addon' | 'workshop'; size: number | null }[];
    modes: Mode[];
    arrivals: Arrival[];
    now: string | null;
    start: { map: string | null; mode: string | null; open: boolean; mode_open: boolean };
}
export interface Player {
    id: number;
    name: string;
    steam: string | null;
    bot: boolean;
    time: string | null;
    ping: number | null;
    loss: number | null;
}
export interface People {
    state: string;
    status: { map: string | null; humans: number | null; bots: number | null; most: number | null; players: Player[] } | null;
    raw: string | null;
    at: number | null;
}
export interface Ban {
    steam: string;
    id: string;
    name: string | null;
    reason: string | null;
    by: string | null;
    at: number | null;
    until: number | null;
}
export interface Bans {
    ulx: boolean;
    running: boolean;
    whole: boolean;
    bans: Ban[];
}
export interface Row {
    id: string;
    group: string;
    kind: 'text' | 'secret' | 'switch' | 'number' | 'decimal' | 'choice';
    value: string | null;
    set: boolean;
    min: number | null;
    max: number | null;
    choices: string[];
    usual: string | null;
}
export type StartName = 'gamemode' | 'map' | 'maxplayers' | 'tickrate';
export interface Sheet {
    state: string;
    there: boolean;
    rows: Row[];
    sum: string;
    start: Record<StartName, { value: string | null; open: boolean }>;
    modes: Mode[];
    maps: string[];
    egg: boolean;
}
export type From = { repo?: string; tag?: string; source?: string; at?: string } | null;
export interface Folder {
    name: string;
    on: boolean;
    content: boolean;
    mode: boolean;
    big: boolean;
    whole: boolean;
    from: From;
}
export interface Addons {
    state: string;
    online: boolean;
    collection: { id: string | null; open: boolean };
    singles: { ids: string[] | null; sum: string; old: boolean };
    downloads: { ids: string[] | null; sum: string; others: string[] };
    fast: boolean;
    folders: Folder[];
    modes: Mode[];
    mode: string | null;
    mode_open: boolean;
    arrivals: Arrival[];
}
export interface Item {
    id: string;
    item: { title: string; size: number; text: string; updated: number; tags: string[] } | null;
    /** Steam was asked about it. */
    known: boolean;
    collection: boolean;
    single: boolean;
    listed: boolean;
    content: boolean | null;
    looked: boolean;
}
export interface Workshop {
    items: Item[];
    gone: boolean;
    stop: string | null;
}
export interface Admin {
    id: string;
    steam: string | null;
    name: string;
    group: string;
    allow: string[];
    deny: string[];
}
export interface Group {
    name: string;
    inherit: string | null;
    target: string | null;
    allow: string[];
}
export interface Admins {
    state: string;
    online: boolean;
    ulib: 'folder' | 'workshop' | null;
    ulx: 'folder' | 'workshop' | null;
    begun: boolean;
    people: Admin[] | null;
    groups: Group[] | null;
    stop: string | null;
    own?: { steam: string; id: string; name: string; group: string }[] | null;
    sum?: string;
}
export interface Plan {
    times: string[];
    days: number[];
    zone: string;
    minutes: number;
    message: string;
    copy: boolean;
}
export interface Data {
    state: string;
    copies: { id: string; at: string; why: 'hand' | 'plan'; by: string | null; size: number; whole: boolean; parts: string[] }[] | null;
    parts: string[] | null;
    plan: Plan | null;
    next: number | null;
    note: string | null;
    leads: number[];
}

type Refusal = { response?: { data?: { stop?: string; about?: Record<string, string | number> } } } | null;
/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as Refusal)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as Refusal)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/garrysmod`;
    const client = useQueryClient();
    const key = (name: string) => ['garrysmod', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all is not. */
        renew: () => client.invalidateQueries({ queryKey: ['garrysmod', uuid], predicate: (query) => query.queryKey[2] !== 'here' }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start' | 'stop') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path), staleTime: 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', 'addons/upload');
    if (to.most && file.size > to.most * 1_048_576) throw { response: { data: { stop: 'too_big' } } };
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject({ response: { data: { stop: 'upload' } } });
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
