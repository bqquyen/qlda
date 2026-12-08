import assert from 'node:assert/strict';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';

const frontend = new URL(process.env.ATTENDANCE_BROWSER_FRONTEND);
const backend = new URL(process.env.ATTENDANCE_BROWSER_API);
const fixture = process.env.ATTENDANCE_BROWSER_FIXTURE_DIR;
assert.equal(frontend.hostname, 'localhost');
assert.equal(backend.hostname, 'localhost');
assert.match(fixture, /^\/tmp\/qlda-phase6-smoke\.[A-Za-z0-9]+$/);
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ?? 'playwright');
const browser = await chromium.launch();
const date = process.env.PHASE6_DATE ?? new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' }).format(new Date());
const dateAt = (offset) => {
  const value = new Date(date + 'T00:00:00Z');
  value.setUTCDate(value.getUTCDate() + offset);
  return value.toISOString().slice(0, 10);
};
const currentMonth = new Date(date.slice(0, 7) + '-01T00:00:00Z');
const previousEnd = new Date(currentMonth.getTime() - 86_400_000).toISOString().slice(0, 10);
const previousStart = previousEnd.slice(0, 7) + '-01';
const failures = [];
const clock = time => writeFileSync(join(fixture, 'browser-time'), `${date}T${time}:00+07:00\n`);

async function login(email, width = 1440, password = 'password') {
  const page = await browser.newPage({ viewport: { width, height: 980 }, timezoneId: 'Asia/Ho_Chi_Minh' });
  page.setDefaultTimeout(10000);
  page.on('pageerror', error => failures.push(error.message));
  await page.goto(new URL('/login', frontend).href);
  await page.locator('#email').fill(email + '@achoen.com');
  await page.locator('#password').fill(password);
  await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await page.waitForURL('**/dashboard');
  await page.locator('#main-content h1').waitFor();
  return page;
}

async function request(page, path, { method = 'GET', body, status = 200, csrf = true } = {}) {
  const result = await page.evaluate(async ({ url, method, body, csrf }) => {
    const token = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
    if (csrf && token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token.split('=')[1]);
    const response = await fetch(url, {
      method, credentials: 'include', headers, body: body === undefined ? undefined : JSON.stringify(body),
    });
    return { status: response.status, body: await response.json() };
  }, { url: new URL('/api' + path, backend).href, method, body, csrf });
  assert.equal(result.status, status, `${method} ${path} ${JSON.stringify(result.body)}`);
  return result.body.data;
}

async function goto(page, path) {
  await page.goto(new URL(path, frontend).href);
  await page.locator('main').waitFor();
}

async function punch(page, action) {
  await page.getByRole('button', { name: action, exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Xác nhận', exact: true }).click();
  await dialog.waitFor({ state: 'hidden' });
}

async function decision(page, path, action) {
  const row = await request(page, path);
  return request(page, path + '/decision', {
    method: 'PATCH', body: { action, version: row.version, reason: 'Kiểm tra tích hợp Phase 6' },
  });
}

try {
  clock('06:00');
  const admin = await login('admin');
  const manager = await login('manager', 820);
  const employee = await login('employee', 390);
  const peer = await login('peer');
  const roles = await request(admin, '/employees/roles');
  const demoSchedule = (await request(employee, '/work-schedules/personal?work_date=' + date))[0];
  const demoProfile = await request(employee, '/profile');
  const newEmployee = await request(admin, '/employees', {
    method: 'POST', status: 201,
    body: { name: 'Nguyễn Tích Hợp', email: 'phase6@achoen.com', password: 'phase6-integration',
      role_id: roles.find(role => role.slug === 'employee').id, store_id: demoSchedule.store_id,
      position_id: demoProfile.employee.position.id, employee_code: 'PHASE6-QA', hire_date: date, is_active: true, pay_basis: 'hourly' },
  });
  const shift = await request(admin, '/shifts', {
    method: 'POST', status: 201, body: { name: 'Ca phục vụ kiểm tra tích hợp', code: 'PHASE6-QA',
      store_id: demoSchedule.store_id, position_id: demoProfile.employee.position.id,
      start_time: '06:00', end_time: '14:00', break_minutes: 30, is_active: true },
  });
  const assignment = await request(admin, '/work-schedules', {
    method: 'POST', status: 201, body: { employee_id: newEmployee.id, store_id: demoSchedule.store_id,
      shift_id: shift.id, work_date: dateAt(1) },
  });
  const recruited = await login('phase6', 390, 'phase6-integration');
  assert.equal((await request(recruited, '/profile')).name, 'Nguyễn Tích Hợp');
  assert.equal((await request(recruited, '/work-schedules/personal?work_date=' + dateAt(1)))[0].id, assignment.id);
  await goto(recruited, '/schedules');
  await recruited.locator('main h1').getByText('Lịch làm việc của tôi').waitFor();
  console.log('A employee onboarding, assignment, login and personal calendar passed');

  await goto(employee, '/attendance');
  await punch(employee, 'Chấm công vào');
  clock('14:00');
  await goto(employee, '/attendance');
  await punch(employee, 'Chấm công ra');
  const report = await request(manager, `/reports/stats?start_date=${date}&end_date=${date}`);
  assert.equal(report.series[0].completed, 1);
  assert.equal(report.payroll, null);
  assert.equal((await request(manager, '/dashboard?date=' + date)).attendance_completed, 1);
  console.log('B browser punches, manager dashboard and reporting passed');

  const leave = await request(recruited, '/leave-requests', {
    method: 'POST', status: 201, body: { leave_type: 'personal', start_date: dateAt(1),
      end_date: dateAt(1), reason: 'Hẹn cá nhân' },
  });
  const approved = await decision(manager, '/leave-requests/' + leave.id, 'approve');
  assert.equal(approved.request.status, 'approved');
  assert.equal(approved.audit.at(-1).status, 'approved');
  const cancelled = (await request(recruited, '/work-schedules/personal?work_date=' + dateAt(1)))[0];
  assert.equal(cancelled.status, 'cancelled');
  await request(recruited, '/attendances/schedules/' + cancelled.id + '/check-in', { method: 'POST', status: 422 });
  assert.equal((await request(recruited, '/dashboard?date=' + date)).leave_pending, 0);
  console.log('C leave submission and approval, cancelled schedule, blocked attendance and persisted audit passed');

  const peerProfile = await request(peer, '/profile');
  const exchangeShifts = await Promise.all([
    [newEmployee.id, dateAt(9), shift.id], [peerProfile.employee.id, dateAt(10), demoSchedule.shift_id],
  ].map(([employee_id, work_date, shift_id]) => request(admin, '/work-schedules', {
    method: 'POST', status: 201,
    body: { employee_id, work_date, store_id: demoSchedule.store_id, shift_id },
  })));
  const exchange = await request(recruited, '/shift-exchange-requests', {
    method: 'POST', status: 201, body: { work_schedule_id: exchangeShifts[0].id,
      target_schedule_id: exchangeShifts[1].id, reason: 'Đổi ngày làm việc' },
  });
  assert.equal((await decision(peer, '/shift-exchange-requests/' + exchange.id, 'accept')).request.status, 'accepted');
  const exchangeResult = await decision(manager, '/shift-exchange-requests/' + exchange.id, 'approve');
  assert.equal(exchangeResult.request.status, 'approved');
  assert.deepEqual(exchangeResult.audit.map(entry => entry.status), ['accepted', 'approved']);
  const selfShifts = await request(recruited, '/work-schedules/personal?work_date=' + dateAt(10));
  const peerShifts = await request(peer, '/work-schedules/personal?work_date=' + dateAt(9));
  assert(selfShifts.some(item => item.id === exchangeShifts[0].id && item.shift_id === demoSchedule.shift_id));
  assert(peerShifts.some(item => item.id === exchangeShifts[1].id && item.shift_id === shift.id));
  console.log('D exchange submission, consent, approval, both calendars and persisted audit passed');

  const payroll = (await request(employee, '/payrolls'))[0];
  assert.equal(payroll.status, 'paid');
  const snapshot = await request(employee, '/payrolls/' + payroll.id);
  assert.equal(snapshot.status, 'paid');
  assert.equal((await request(admin, '/payroll-periods'))[0].status, 'locked');
  const financials = await request(admin, '/reports/stats?start_date=' + previousStart + '&end_date=' + previousEnd);
  assert.equal(financials.payroll.paid, '200000');
  await request(admin, '/payrolls/' + payroll.id, {
    method: 'PATCH', status: 422, body: { status: 'confirmed', review_version: '0'.repeat(64) },
  });
  assert.deepEqual(await request(employee, '/payrolls/' + payroll.id), snapshot);
  await goto(employee, '/payroll');
  await employee.getByText('Kỳ lương tháng ' + previousStart.slice(5, 7) + '/' + previousStart.slice(0, 4)).first().waitFor();
  await employee.getByRole('button', { name: 'Chi tiết', exact: true }).first().click();
  await employee.getByRole('button', { name: 'In phiếu lương' }).waitFor();
  await employee.emulateMedia({ media: 'print' });
  assert.equal(await employee.locator('.payslip-print').evaluate(el => getComputedStyle(el).visibility), 'visible');
  assert.equal(await employee.locator('#main-content').evaluate(el => getComputedStyle(el).visibility), 'hidden');
  await employee.emulateMedia({ media: 'screen' });
  await employee.getByRole('dialog').getByRole('button', { name: 'Đóng', exact: true }).click();
  console.log('E paid historical overnight payroll and own payslip passed');

  const remote = (await request(admin, '/employees?per_page=100'))
    .find(row => row.store && row.store.id !== demoSchedule.store_id);
  assert(remote, 'The demo must have another store with employees');
  await request(manager, '/employees/' + remote.id, { status: 403 });
  const staff = await request(manager, '/employees/' + newEmployee.id);
  assert(!('pay_basis' in staff));
  assert(!('hourly_rate' in staff.position));
  assert(!('base_salary' in staff.position));
  await request(employee, '/employees/' + newEmployee.id, { status: 403 });
  await request(peer, '/payrolls/' + payroll.id, { status: 404 });
  await request(manager, '/payrolls', { status: 403 });
  await request(employee, '/reports/stats?start_date=' + date + '&end_date=' + date, { status: 403 });
  await request(employee, '/auth/logout', { method: 'POST', status: 419, csrf: false });
  await employee.getByRole('button', { name: 'Mở menu' }).click();
  await employee.getByRole('link', { name: 'Lịch làm việc của tôi' }).waitFor();
  await employee.keyboard.press('Escape');
  await employee.getByRole('button', { name: 'Tìm trang' }).click();
  await employee.getByRole('searchbox', { name: 'Tên trang' }).fill('cham cong');
  await employee.getByRole('dialog').getByRole('link', { name: 'Chấm công' }).click();
  await employee.waitForURL('**/attendance');
  await admin.getByRole('button', { name: 'Thu gọn thanh bên' }).click();
  assert.equal(await admin.getByRole('button', { name: 'Mở rộng thanh bên' }).getAttribute('aria-expanded'), 'false');
  const shiftIndex = await request(admin, '/shifts?per_page=100&store_id=' + demoSchedule.store_id);
  const night = shiftIndex.find(item => item.name === 'Ca tối');
  const carry = await request(employee, '/work-schedules/personal?calendar=1&start_date=' + dateAt(5) + '&end_date=' + dateAt(5));
  assert(carry.some(row => row.shift_id === night.id && row.work_date === dateAt(4)));

  const directory = await request(admin, '/employees?store_id=' + demoSchedule.store_id + '&per_page=100');
  const others = directory.filter(row => row.user?.role?.slug === 'employee' &&
    ![newEmployee.id, peerProfile.employee.id, demoProfile.employee.id].includes(row.id) &&
    row.position.id === demoProfile.employee.position.id && row.is_active);
  const workers = [newEmployee, ...others];
  while (workers.length < 4) {
    const index = workers.length;
    workers.push(await request(admin, '/employees', {
      method: 'POST', status: 201,
      body: { name: 'Nhân viên lịch ' + index, email: `calendar${index}@achoen.com`,
        password: 'phase6-integration', role_id: roles.find(role => role.slug === 'employee').id,
        store_id: demoSchedule.store_id, position_id: demoProfile.employee.position.id,
        employee_code: 'PHASE6-CAL-' + index, hire_date: date, is_active: true },
    }));
  }
  const assignments = workers.slice(0, 4).flatMap(worker =>
    Array.from({ length: 27 }, (_, index) => ({
      employee_id: worker.id, shift_id: shift.id,
      work_date: dateAt(index + 11),
    }))
  );
  for (const batch of [assignments.slice(0, 100), assignments.slice(100)]) {
    const result = await request(admin, '/work-schedules/bulk', {
      method: 'POST', body: { assignments: batch },
    });
    assert.equal(result.success_count, batch.length);
  }
  const range = '&start_date=' + dateAt(11) + '&end_date=' + dateAt(37);
  const calendar = await request(admin, '/work-schedules?calendar=1&store_id=' + demoSchedule.store_id + range);
  assert(calendar.length >= 108);
  const filtered = await request(admin, '/work-schedules?calendar=1&employee_id=' + newEmployee.id + range);
  assert.equal(filtered.length, 27);
  await goto(admin, '/schedules');
  await admin.locator('button').filter({ hasText: /^tu(?:ầ|â\u0300)n$/i }).click();
  await admin.locator('button').filter({ hasText: /^tháng$/i }).click();
  await admin.getByRole('combobox', { name: 'Cửa hàng', exact: true }).selectOption(String(demoSchedule.store_id));
  await admin.getByRole('textbox', { name: 'Tìm nhân viên' }).fill('PHASE6-QA');
  await admin.getByRole('combobox', { name: 'Nhân viên', exact: true }).selectOption(String(newEmployee.id));
  console.log('Calendar week/month switching, store/employee filters, overnight carry-in and 108 range events passed');

  await request(admin, '/employees/' + newEmployee.id, {
    method: 'PATCH', body: { is_active: false },
  });
  await request(recruited, '/auth/user', { status: 401 });
  assert.deepEqual(failures, []);
  console.log('F role restrictions, compensation confidentiality, CSRF, mobile navigation and keyboard dismissal passed');
} finally {
  await browser.close();
}
