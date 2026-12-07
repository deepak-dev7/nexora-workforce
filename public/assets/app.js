'use strict';

const root = document.documentElement;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
const dialog = (name) => document.getElementById(name);
const search = dialog('search-dialog');
const confirmation = dialog('confirm-dialog');
let pendingConfirm;
let skipConfirm;

try {
  if (sessionStorage.getItem('nexora-sidebar') === 'collapsed') root.classList.add('sidebar-collapsed');
} catch {
  // Sidebar state remains available for the current page.
}

function toast(message) {
  const notice = document.createElement('div');
  notice.className = 'toast';
  notice.role = 'status';
  notice.textContent = message;
  document.body.append(notice);
  setTimeout(() => notice.remove(), 4000);
}

document.addEventListener('click', async (event) => {
  const open = event.target.closest('[data-open]');
  if (open) {
    const target = dialog(open.dataset.open);
    if (target && !target.open) target.showModal();
    if (target === search) search.querySelector('input')?.focus();
  }
  const close = event.target.closest('[data-close]');
  if (close) close.closest('dialog')?.close();
  const dismiss = event.target.closest('[data-dismiss]');
  if (dismiss) dismiss.closest('.toast')?.remove();
  if (event.target.closest('[data-sidebar]')) {
    if (matchMedia('(max-width: 780px)').matches) {
      root.classList.toggle('menu-open');
    } else {
      const collapsed = root.classList.toggle('sidebar-collapsed');
      try { sessionStorage.setItem('nexora-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch {}
    }
  }
  document.querySelectorAll('details.popover[open]').forEach((item) => {
    if (!item.contains(event.target)) item.open = false;
  });
  if (event.target.closest('[data-go-back]')) {
    if (document.referrer.startsWith(location.origin + '/')) history.back();
    else location.href = '/';
  }
  if (event.target.closest('[data-print]')) window.print();
  if (event.target.closest('[data-theme-toggle]')) {
    const button = event.target.closest('[data-theme-toggle]');
    button.disabled = true;
    const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try {
      const result = await fetch('/api/preferences', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' },
        body: new URLSearchParams({ theme }),
      });
      if (!result.ok) throw new Error('Could not save color theme.');
      root.dataset.theme = theme;
      renderCharts();
    } catch (error) {
      toast(error.message);
    } finally {
      button.disabled = false;
    }
  }
});

document.addEventListener('keydown', (event) => {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && search) {
    event.preventDefault();
    if (!search.open) search.showModal();
    search.querySelector('input').focus();
  }
  if (event.key === 'Escape') {
    const activeDialog = document.querySelector('dialog[open]:modal');
    if (activeDialog) {
      event.preventDefault();
      activeDialog.close();
    }
    root.classList.remove('menu-open');
  }
});

document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!form.matches('form[data-confirm]') || !confirmation) return;
  if (skipConfirm === form) {
    skipConfirm = null;
    return;
  }
  event.preventDefault();
  pendingConfirm = { form, submitter: event.submitter };
  confirmation.querySelector('[data-confirm-message]').textContent = form.dataset.confirm;
  confirmation.showModal();
});
confirmation?.querySelector('[data-confirm-accept]').addEventListener('click', () => {
  if (!pendingConfirm) return;
  const { form, submitter } = pendingConfirm;
  pendingConfirm = null;
  confirmation.close();
  skipConfirm = form;
  form.requestSubmit(submitter || undefined);
});

document.querySelectorAll('dialog').forEach((item) => {
  item.addEventListener('click', (event) => {
    if (event.target !== item) return;
    const box = item.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) item.close();
  });
});

if (search) {
  const input = search.querySelector('input');
  const results = search.querySelector('#search-results');
  let timer;
  let request;
  const message = (text) => {
    const p = document.createElement('p');
    p.textContent = text;
    results.replaceChildren(p);
  };
  input.addEventListener('input', () => {
    clearTimeout(timer);
    request?.abort();
    const q = input.value.trim();
    if (q.length < 2) {
      message('Enter at least two characters to search.');
      return;
    }
    const skeleton = document.createElement('div');
    skeleton.className = 'skeleton';
    skeleton.setAttribute('aria-label', 'Searching');
    results.replaceChildren(skeleton);
    timer = setTimeout(async () => {
      request = new AbortController();
      try {
        const response = await fetch('/api/search?' + new URLSearchParams({ q }), { signal: request.signal, headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Search is temporarily unavailable.');
        const data = await response.json();
        if (!data.results.length) {
          message('No employees, customers or invoices match this search.');
          return;
        }
        const links = data.results.map((row) => {
          const link = document.createElement('a');
          const label = document.createElement('span');
          const detail = document.createElement('small');
          link.href = row.path;
          label.textContent = row.label;
          detail.textContent = row.detail;
          link.append(label, detail);
          return link;
        });
        results.replaceChildren(...links);
      } catch (error) {
        if (error.name !== 'AbortError') message(error.message);
      }
    }, 160);
  });
  search.addEventListener('keydown', (event) => {
    const links = [...results.querySelectorAll('a')];
    if (!links.length || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
    event.preventDefault();
    const index = links.indexOf(document.activeElement);
    if (event.key === 'ArrowDown') links[(index + 1) % links.length].focus();
    else if (index > 0) links[index - 1].focus();
    else input.focus();
  });
}

document.querySelectorAll('[data-range-filter]').forEach((form) => {
  const range = form.querySelector('[name=range]');
  const dates = form.querySelector('[data-range-dates]');
  function update() {
    const custom = range.value === 'custom';
    dates.hidden = !custom;
    dates.querySelectorAll('input').forEach((input) => { input.required = custom; });
  }
  range.addEventListener('change', update);
  update();
});

const wizard = document.querySelector('[data-wizard]');
if (wizard) {
  const steps = [...wizard.querySelectorAll('[data-wizard-step]')];
  const next = wizard.querySelector('[data-wizard-next]');
  const previous = wizard.querySelector('[data-wizard-prev]');
  const submit = wizard.querySelector('[data-wizard-submit]');
  let step = 0;
  function show(focus = false) {
    steps.forEach((item, index) => { item.hidden = step !== index; });
    [...wizard.querySelector('.wizard-progress').children].forEach((item, index) => item.classList.toggle('current', index === step));
    next.hidden = step === steps.length - 1;
    submit.hidden = !next.hidden;
    previous.hidden = step === 0;
    if (focus) steps[step].querySelector('input,select')?.focus();
  }
  next.addEventListener('click', () => {
    const invalid = steps[step].querySelector(':invalid');
    if (invalid) { invalid.reportValidity(); return; }
    step += 1;
    show(true);
  });
  previous.addEventListener('click', () => { step -= 1; show(true); });
  wizard.addEventListener('invalid', (event) => {
    const index = steps.indexOf(event.target.closest('[data-wizard-step]'));
    if (index !== -1 && index !== step) { step = index; show(); }
  }, true);
  show();
}

const attendanceEditor = dialog('attendance-editor');
if (attendanceEditor) {
  const form = attendanceEditor.querySelector('form');
  const error = form.querySelector('.form-error');
  let selectedCell;
  document.querySelectorAll('[data-attendance-cell]').forEach((cell) => {
    cell.addEventListener('click', () => {
      selectedCell = cell;
      const d = cell.dataset;
      form.elements.employee_id.value = d.employee;
      form.elements.work_date.value = d.date;
      form.elements.status.value = d.status === 'missing' ? 'present' : d.status;
      form.elements.check_in.value = d.in;
      form.elements.check_out.value = d.out;
      form.elements.next_day.checked = d.next === '1';
      form.elements.reason.required = d.existing === '1';
      form.elements.reason.value = '';
      form.querySelector('[data-attendance-summary]').textContent = d.name + ' · ' + d.date;
      error.hidden = true;
      attendanceEditor.showModal();
    });
  });
  form.elements.status.addEventListener('change', () => {
    if (!['present', 'half_day'].includes(form.elements.status.value)) {
      form.elements.check_in.value = '';
      form.elements.check_out.value = '';
      form.elements.next_day.checked = false;
    }
  });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    error.hidden = true;
    const submit = form.querySelector('button[type=submit], button:not([type])');
    if (submit) submit.disabled = true;
    try {
      const response = await fetch('/api/attendance', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' },
        body: new URLSearchParams(new FormData(form)),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Attendance could not be saved.');
      sessionStorage.setItem('nexora-attendance-saved', selectedCell.dataset.date);
      location.reload();
    } catch (problem) {
      error.textContent = problem.message;
      error.hidden = false;
    } finally {
      if (submit) submit.disabled = false;
    }
  });
  try {
    if (sessionStorage.getItem('nexora-attendance-saved')) {
      sessionStorage.removeItem('nexora-attendance-saved');
      toast('Attendance saved.');
    }
  } catch {}
}

const invoice = document.querySelector('[data-invoice-form]');
if (invoice) {
  const lines = invoice.querySelector('[data-lines]');
  const scale = Number(invoice.dataset.scale);
  const formatter = new Intl.NumberFormat('en-IN', { style: 'currency', currency: invoice.dataset.currency });
  let index = lines.children.length;
  const decimal = (raw, digits) => {
    if (!/^\d{1,11}(\.\d{1,3})?$/.test(raw)) return 0n;
    const [whole, fraction = ''] = raw.split('.');
    if (fraction.length > digits) return 0n;
    return BigInt(whole + fraction.padEnd(digits, '0'));
  };
  const round = (value, divisor) => (2n * value + divisor) / (2n * divisor);
  const format = (minor) => formatter.format(Number(minor) / (10 ** scale));
  function recalculate() {
    let subtotal = 0n;
    let tax = 0n;
    lines.querySelectorAll('[data-line]').forEach((line) => {
      const value = (name, places) => decimal(line.querySelector('[data-money=' + name + ']').value.trim(), places);
      const quantity = value('quantity', 3);
      const price = value('price', scale);
      const discount = value('discount', 2);
      const taxRate = value('tax', 2);
      const lineSubtotal = discount <= 10000n ? round(quantity * price * (10000n - discount), 10000000n) : 0n;
      const lineTax = taxRate <= 10000n ? round(lineSubtotal * taxRate, 10000n) : 0n;
      line.querySelector('[data-line-total]').textContent = format(lineSubtotal + lineTax);
      subtotal += lineSubtotal;
      tax += lineTax;
    });
    invoice.querySelector('[data-subtotal]').textContent = format(subtotal);
    invoice.querySelector('[data-tax]').textContent = format(tax);
    invoice.querySelector('[data-total]').textContent = format(subtotal + tax);
    invoice.querySelector('[data-add-line]').disabled = lines.children.length >= 100;
    lines.querySelectorAll('[data-remove-line]').forEach((button) => { button.disabled = lines.children.length <= 1; });
  }
  invoice.addEventListener('input', recalculate);
  invoice.querySelector('[data-add-line]').addEventListener('click', () => {
    if (lines.children.length >= 100) return;
    const template = invoice.querySelector('[data-line-template]');
    lines.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', String(index++)));
    lines.lastElementChild.querySelector('textarea')?.focus();
    recalculate();
  });
  lines.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-remove-line]');
    if (remove && lines.children.length > 1) {
      remove.closest('[data-line]').remove();
      recalculate();
    }
  });
  invoice.elements.customer_id.addEventListener('change', () => {
    const days = Number(invoice.elements.customer_id.selectedOptions[0]?.dataset.paymentDays ?? 30);
    const from = invoice.elements.document_date.value;
    if (!from) return;
    const due = new Date(from + 'T12:00:00Z');
    due.setUTCDate(due.getUTCDate() + days);
    invoice.elements.due_date.value = due.toISOString().slice(0, 10);
  });
  recalculate();
}

document.querySelectorAll('[data-add-component]').forEach((add) => {
  const form = add.closest('form');
  const list = form.querySelector('[data-components]');
  const template = form.querySelector('[data-component-template]');
  let next = 0;
  add.addEventListener('click', () => {
    if (list.children.length >= 30) return;
    list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', String(next++)));
    list.lastElementChild.querySelector('input')?.focus();
    add.disabled = list.children.length >= 30;
  });
  list.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-remove-component]');
    if (remove) remove.closest('.component-row').remove();
    add.disabled = list.children.length >= 30;
  });
});

const charts = [];
const chartTemplate = document.getElementById('chart-data');
let chartData;
if (chartTemplate) {
  try { chartData = JSON.parse(chartTemplate.content.textContent); } catch {}
}

function renderCharts() {
  if (!chartData || !window.Chart) return;
  for (const chart of charts.splice(0)) chart.destroy();
  const data = chartData;
  const style = getComputedStyle(root);
  const gridColor = style.getPropertyValue('--chart-grid').trim();
  const muted = style.getPropertyValue('--muted').trim();
  const surface = style.getPropertyValue('--surface').trim();
  const colors = ['#6b5ce7', '#9b86f3', '#68a2f4', '#55b9a9', '#edb66b', '#e1849c', '#9da7c1', '#526995'];
  const percentScale = data.currency === 'JPY' ? 1 : 100;
  const short = (value) => new Intl.DateTimeFormat('en', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(value + 'T12:00:00Z'));
  const trend = Object.entries(data.trend || {}).filter(([day]) => !data.today || day <= data.today);
  const dates = trend.map(([day]) => short(day));
  const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: data.currency || 'INR', notation: 'compact' });
  const currencyFormat = (value) => money.format(value / percentScale);
  const numeric = (value) => String(value);
  const line = (label, values, color, fill = false) => ({
    label, data: values, borderColor: color, backgroundColor: color, borderWidth: 2,
    tension: 0.32, pointRadius: values.length < 9 ? 3 : 0, pointHoverRadius: 5, pointBorderWidth: 2,
    pointBackgroundColor: surface, pointBorderColor: color, fill,
  });
  const bar = (label, values, color) => ({ label, data: values, backgroundColor: color, borderRadius: 5, maxBarThickness: 35 });
  const doughnut = (label, value, palette = colors) => ({ label, data: Object.values(value || {}), backgroundColor: palette,
    borderColor: surface, borderWidth: 2, hoverOffset: 5 });
  const group = (chart) => {
    const revenue = Object.values(data.revenue || {});
    const months = Object.keys(data.revenue || {});
    switch (chart) {
      case 'attendance': return ['line', dates, [
        line('Present', trend.map(([, value]) => value.present), colors[0], true),
        line('Absent', trend.map(([, value]) => value.absent), colors[5]),
      ], numeric];
      case 'department': return ['doughnut', Object.keys(data.dept || {}), [doughnut('Employees', data.dept)], numeric];
      case 'leave': return ['doughnut', Object.keys(data.leaveMix || {}), [doughnut('Leave days', data.leaveMix, [colors[0],colors[5]])], numeric];
      case 'invoice': return ['doughnut', Object.keys(data.invoiceMix || {}), [doughnut('Invoices', data.invoiceMix)], numeric];
      case 'payroll': return ['bar', Object.keys(data.payrollTrend || {}).map(short), [bar('Net payroll', Object.values(data.payrollTrend || {}), colors[0])], currencyFormat];
      case 'overtime': return ['line', dates, [line('Overtime hours', trend.map(([, value]) => Math.round(value.overtime / 6) / 10), colors[3])], numeric];
      case 'revenue': return ['bar', months, [bar('Invoiced sales', revenue.map((row) => row.sales), colors[0]), bar('Cash receipts', revenue.map((row) => row.received), colors[3])], currencyFormat];
      case 'expense': return ['bar', months, [bar('Invoiced sales', revenue.map((row) => row.sales), colors[0]), bar('Operating expenses', revenue.map((row) => row.expenses), colors[4])], currencyFormat];
      default: return null;
    }
  };

  document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
    const settings = group(canvas.dataset.chart);
    if (!settings) return;
    const [type, labels, datasets, format] = settings;
    const compact = Boolean(canvas.closest('.doughnut'));
    const dashboard = Boolean(canvas.closest('.principal-chart'));
    const ctx = canvas.getContext('2d');
    if (dashboard && datasets[0]) {
      const gradient = ctx.createLinearGradient(0, 0, 0, 210);
      gradient.addColorStop(0, '#7665f149');
      gradient.addColorStop(1, '#9788f005');
      datasets[0].backgroundColor = gradient;
    }
    const zero = labels.length === 0 || (type === 'doughnut' && datasets.every((set) => set.data.every((v) => !Number(v))));
    const existing = canvas.parentElement.querySelector('.chart-empty');
    if (existing) existing.remove();
    canvas.hidden = zero;
    if (zero) {
      const note = document.createElement('div');
      note.className = 'empty-state chart-empty';
      note.textContent = 'No records in this range.';
      canvas.parentElement.append(note);
      return;
    }
    const label = { color: muted, font: { family: 'Inter, system-ui', size: 10 }, usePointStyle: true, boxWidth: 7, padding: 12 };
    charts.push(new Chart(ctx, {
      type,
      data: { labels, datasets },
      options: {
        responsive: true, maintainAspectRatio: false, animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 },
        color: muted, font: { family: 'Inter, system-ui', size: 10 },
        interaction: { mode: type === 'doughnut' ? 'nearest' : 'index', intersect: false },
        ...(type === 'doughnut' ? { cutout: compact ? '76%' : '68%' } : {
          layout: { padding: { top: 4, left: 3, right: 5 } },
          scales: {
            x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, maxTicksLimit: dashboard ? 8 : 9, maxRotation: 0 } },
            y: { beginAtZero: true, border: { display: false, dash: [3, 4] }, grid: { color: gridColor, drawTicks: false },
              ticks: { padding: 8, color: muted, maxTicksLimit: 6, precision: type === 'line' && canvas.dataset.chart === 'overtime' ? 1 : 0, callback: format } },
          },
        }),
        plugins: {
          legend: { display: !compact && !dashboard, position: 'bottom', labels: label },
          tooltip: { padding: 9, callbacks: { label: (ctx) => ctx.dataset.label + ' · ' + format(ctx.raw) } },
        },
      },
    }));
  });
}
renderCharts();
