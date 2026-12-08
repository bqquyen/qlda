import type { QueryClient } from '@tanstack/react-query';

export async function refreshWorkforce(client: QueryClient, affectedSchedules: number[] = []) {
  await Promise.all([
    ...affectedSchedules.map(id => client.invalidateQueries({ queryKey: ['schedule', id] })),
    ...['schedules', 'dashboard', 'attendance', 'reports'].map(key => client.invalidateQueries({ queryKey: [key] })),
    client.invalidateQueries({ queryKey: ['workforce'], predicate: query => query.queryKey[2] !== 'options' }),
    client.invalidateQueries({ queryKey: ['workforce', '/api/shift-exchange-requests', 'options'], refetchType: 'none' }),
  ]);
}
