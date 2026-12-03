import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const fixtureDirectory = process.env.ATTENDANCE_BROWSER_FIXTURE_DIR;
assert(fixtureDirectory?.startsWith('/tmp/'), 'Use a disposable fixture directory in /tmp.');
const frontend = new URL(process.env.ATTENDANCE_BROWSER_FRONTEND);
const api = new URL(process.env.ATTENDANCE_BROWSER_API);
assert.equal(frontend.hostname, 'localhost');
assert.equal(api.hostname, 'localhost');
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ?? 'playwright');
const ids = JSON.parse(readFileSync(join(fixtureDirectory, 'browser-ids.json'), 'utf8'));
const schedule = '/api/attendances/schedules/';
const errors = [];
const clock = time => writeFileSync(join(fixtureDirectory, 'browser-time'), time + '\n');
const capture = (page, name) => page.screenshot({ path: join(fixtureDirectory, name + '.png'), animations: 'disabled' });

async function request(page, path, method = 'GET', data, csrf = true) {
  return page.evaluate(async ({ origin, path, method, data, csrf }) => {
    const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
    const headers = { Accept: 'application/json' };
    if (data !== undefined) headers['Content-Type'] = 'application/json';
    if (csrf && cookie && method !== 'GET') headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
    const response = await fetch(origin + path, {
      method, credentials: 'include', headers, body: data === undefined ? undefined : JSON.stringify(data),
    });
    return { status: response.status, body: await response.json() };
  }, { origin: api.origin, path, method, data, csrf });
}

async function login(browser, role, width = 1440) {
  const page = await browser.newPage({ viewport: { width, height: 980 }, timezoneId: 'Asia/Ho_Chi_Minh', locale: 'vi-VN' });
  page.on('pageerror', error => errors.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error' && !/server responded with a status of (409|419|422)\b/.test(message.text())) {
      errors.push(message.text());
    }
  });
  await page.goto(new URL('/login', frontend).href);
  await page.locator('#email').fill(role + '@achoen.com');
  await page.locator('#password').fill('password');
  await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await page.waitForURL('**/dashboard');
  assert.equal((await request(page, '/api/auth/user')).body.user.role.slug, role);
  await page.goto(new URL('/attendance', frontend).href);
  return page;
}

async function submitPunch(page, action, id) {
  await page.getByRole('button', { name: action === 'check-in' ? 'Chấm công vào' : 'Chấm công ra', exact: true }).click();
  const response = page.waitForResponse(result => new URL(result.url()).pathname === schedule + id + '/' + action);
  await page.getByRole('dialog').getByRole('button', { name: 'Xác nhận' }).click();
  const result = await response;
  assert.equal(result.status(), 200);
  await page.getByText(action === 'check-in' ? 'Chấm công vào thành công.' : 'Chấm công ra thành công.').waitFor();
  return (await result.json()).data;
}

const browser = await chromium.launch();
try {
  clock('2026-12-03T22:00:00+07:00');
  let employee = await login(browser, 'employee', 390);
  const noCsrf = await request(employee, schedule + ids.night + '/check-in', 'POST', {}, false);
  assert.equal(noCsrf.status, 419);
  await submitPunch(employee, 'check-in', ids.night);
  await employee.context().close();

  clock('2026-12-04T05:30:00+07:00');
  employee = await login(browser, 'employee', 390);
  const blocked = await request(employee, schedule + ids.day + '/check-in', 'POST');
  assert.equal(blocked.status, 422);
  assert.match(blocked.body.message, /còn ca đang mở/);
  await employee.getByRole('button', { name: 'Chấm công ra', exact: true }).waitFor();
  await capture(employee, '01-employee-open-night');
  clock('2026-12-04T06:00:00+07:00');
  const completed = await submitPunch(employee, 'check-out', ids.night);
  assert.equal(completed.actual_work_seconds, 28800);
  await employee.getByRole('button', { name: 'Chuyển chế độ sáng hoặc tối' }).click();
  await employee.locator('html.dark').waitFor();
  assert.equal(await employee.locator('body').evaluate(body => getComputedStyle(body).backgroundColor), 'rgb(20, 19, 17)');
  assert.equal(await employee.evaluate(() => document.documentElement.scrollWidth), 390);
  await capture(employee, '02-employee-dark-overnight-completed');

  const admin = await login(browser, 'admin');
  const manager = await login(browser, 'manager');
  await admin.getByRole('heading', { name: 'Quản lý chấm công' }).waitFor();
  await capture(admin, '03-admin-attendance');
  await manager.getByRole('row').filter({ hasText: 'Vắng mặt' }).getByRole('button', { name: 'Xem chi tiết' }).click();
  const dialog = manager.getByRole('dialog');
  await dialog.getByLabel('Giờ vào thực tế').fill('2026-12-02T22:05');
  await dialog.getByLabel('Giờ ra thực tế').fill('2026-12-03T06:00');
  await dialog.getByLabel('Lý do điều chỉnh').fill('Giờ của nhân viên ban đầu');
  assert.equal((await request(admin, '/api/work-schedules/' + ids.stale, 'PUT', { employee_id: ids.replacement })).status, 200);
  const staleResponse = manager.waitForResponse(result => result.request().method() === 'PATCH');
  await dialog.getByRole('button', { name: 'Lưu điều chỉnh' }).click();
  assert.equal((await staleResponse).status(), 409);
  await dialog.getByText('Nhân Viên Thay Ca · Ca tối').waitFor();
  await dialog.getByText(/Dữ liệu đã thay đổi/).waitFor();
  assert.equal(await dialog.getByLabel('Giờ vào thực tế').inputValue(), '');
  assert.equal(await dialog.getByLabel('Giờ ra thực tế').inputValue(), '');
  assert.equal(await dialog.getByLabel('Lý do điều chỉnh').inputValue(), '');
  assert.equal((await request(admin, schedule + ids.stale)).body.data.attendance.id, null);
  await capture(manager, '04-manager-refreshed-conflict');
  await dialog.getByLabel('Giờ vào thực tế').fill('2026-12-02T22:06');
  await dialog.getByLabel('Giờ ra thực tế').fill('2026-12-03T06:00');
  await dialog.getByLabel('Lý do điều chỉnh').fill('Đã đối soát nhân viên thay ca');
  await dialog.getByRole('button', { name: 'Lưu điều chỉnh' }).click();
  await manager.getByText('Đã lưu điều chỉnh chấm công.').waitFor();
  const reconciled = (await request(admin, schedule + ids.stale)).body.data.attendance;
  assert.equal(reconciled.employee.id, ids.replacement);
  assert.equal(reconciled.actual_work_seconds, 28440);
  await capture(manager, '05-manager-reconciled');
  assert.deepEqual(errors, []);
  console.log('Chromium ADMIN, MANAGER, EMPLOYEE passed: cookie login, CSRF 419, overlap 422, overnight checkout, conflict 409, clean refreshed form, reconciliation, light/dark.');
} finally {
  await browser.close();
}
