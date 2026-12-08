import assert from 'node:assert/strict';
import test from 'node:test';
import { QueryClient, QueryObserver } from '@tanstack/react-query';
import { refreshWorkforce } from '../src/components/hrm/workforce/refresh-workforce.ts';

test('a workforce approval refreshes affected schedule details, calendars and dashboard', async () => {
  const client = new QueryClient({ defaultOptions: { queries: { staleTime: Infinity } } });
  let status = 'scheduled';
  const detail = { queryKey: ['schedule', 1], queryFn: async () => status };
  const calendar = { queryKey: ['schedules', true], queryFn: async () => [status] };
  const dashboard = { queryKey: ['dashboard'], queryFn: async () => Number(status === 'scheduled') };
  const report = { queryKey: ['reports', { start_date: '2026-12-01' }], queryFn: async () => Number(status === 'scheduled') };
  const inactive = { queryKey: ['schedule', 2], queryFn: async () => status };
  const unrelated = ['schedule', 3];
  client.setQueryData(unrelated, 'scheduled');
  await Promise.all([detail, calendar, dashboard, report, inactive].map(query => client.fetchQuery(query)));
  const subscriptions = [detail, calendar, dashboard, report].map(query => new QueryObserver(client, query).subscribe(() => {}));

  try {
    status = 'cancelled';
    await refreshWorkforce(client, [1, 2]);
    assert.equal(client.getQueryData(detail.queryKey), 'cancelled');
    assert.deepEqual(client.getQueryData(calendar.queryKey), ['cancelled']);
    assert.equal(client.getQueryData(dashboard.queryKey), 0);
    assert.equal(client.getQueryData(report.queryKey), 0);
    assert.equal(client.getQueryState(inactive.queryKey).isInvalidated, true);
    assert.equal(await client.fetchQuery(inactive), 'cancelled');
    assert.equal(client.getQueryState(unrelated).isInvalidated, false);
  } finally {
    subscriptions.forEach(unsubscribe => unsubscribe());
    client.clear();
  }
});
