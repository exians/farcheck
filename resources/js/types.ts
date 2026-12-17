export const workerStates = {
    online: 'На связи', offline: 'Нет связи', waiting: 'Ожидает запуска',
    pairing: 'Ожидает привязки', expired: 'Код истёк', revoked: 'Доступ отозван',
};
export type Worker = { id: number; name: string; is_local?: boolean; status?: keyof typeof workerStates };
export type Reading = {
    id: number;
    worker_id: number;
    scheduled: number;
    revision: number;
    worker: string;
    type: Monitor['type'];
    status: 'pending' | 'ok' | 'warning' | 'failed' | 'missing';
    time: number;
    duration_ms: number | null;
    http_code: number | null;
    expires_at: number | null;
    remaining_days: number | null;
    error: string | null;
};
export type Project = { id: number; name: string };
export type Account = { id: number; name: string; is_admin: boolean };
export type Role = 'viewer' | 'editor';
export type Monitor = {
    id: number;
    type: 'http' | 'tls';
    enabled: boolean;
    interval_seconds: number;
    timeout_seconds: number;
};
export type Summary = {
    status: 'paused' | 'unknown' | 'down' | 'partial' | 'insufficient' | 'warning' | 'up';
    assigned: boolean;
    time: number | null;
    received: number | null;
    total: number | null;
    incident: {
        id: number;
        scope: 'partial' | 'full';
        started: number;
        confirmed: number;
        affected: { name: string; missing: boolean }[];
    } | null;
};
export type Site = {
    id: number;
    name: string;
    url: string;
    paused: boolean;
    workers: Worker[];
    monitors: Monitor[];
};
