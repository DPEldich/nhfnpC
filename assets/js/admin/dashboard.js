(() => {
  const canvas = document.getElementById('finance-chart');
  const buckets = JSON.parse(canvas.dataset.buckets);
  const root = document.documentElement;
  const style = getComputedStyle(root);
  const color = name => style.getPropertyValue(name).trim();
  const money = new Intl.NumberFormat('vi-VN');
  const axis = { color: color('--text-secondary'), font: { size: 11 } };
  const chart = new Chart(canvas, {
    type: 'bar',
    data: {
      labels: Object.keys(buckets),
      datasets: ['income', 'expense'].map((type, i) => ({
        label: i ? 'Chi' : 'Thu', data: Object.values(buckets).map(bucket => bucket[type]),
        backgroundColor: color('--chart-' + type), borderRadius: 4, maxBarThickness: 28
      }))
    },
    options: {
      responsive: true, maintainAspectRatio: false, locale: 'vi-VN',
      animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 200 },
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { display: false }, tooltip: { callbacks: {
        label: item => item.dataset.label + ': ' + money.format(item.parsed.y) + ' ₫'
      } } },
      scales: {
        x: { grid: { display: false }, border: { display: false }, ticks: { ...axis, maxRotation: 0, autoSkip: true } },
        y: { beginAtZero: true, border: { display: false }, grid: { color: color('--border-hairline') },
          ticks: { ...axis, maxTicksLimit: 5, callback: value => new Intl.NumberFormat('vi-VN', { notation: 'compact' }).format(value) } }
      }
    }
  });
  new MutationObserver(() => {
    chart.options.scales.x.ticks.color = chart.options.scales.y.ticks.color = color('--text-secondary');
    chart.options.scales.y.grid.color = color('--border-hairline');
    chart.data.datasets[0].backgroundColor = color('--chart-income');
    chart.data.datasets[1].backgroundColor = color('--chart-expense');
    chart.update('none');
  }).observe(root, { attributes: true, attributeFilter: ['data-bs-theme'] });

  const finance = document.querySelector('#finance-filter');
  finance.elements.date.addEventListener('change', () => {
    if (finance.reportValidity()) finance.requestSubmit(finance.querySelector('[aria-pressed="true"]'));
  });
  const ranking = document.querySelector('#ranking-filter');
  ranking.elements.from.addEventListener('input', () => { ranking.elements.to.min = ranking.elements.from.value; });
  ranking.elements.to.min = ranking.elements.from.value;
  ranking.elements.sort.addEventListener('change', () => {
    const body = document.querySelector('#customer-table tbody');
    const direction = ranking.elements.sort.value === 'asc' ? -1 : 1;
    const rows = Array.from(body.rows).sort((a, b) => direction * (a.dataset.rank - b.dataset.rank));
    body.append(...rows);
    finance.elements.sort.value = ranking.elements.sort.value;
    const url = new URL(location.href);
    url.searchParams.set('sort', ranking.elements.sort.value);
    history.replaceState(null, '', url);
    const exportRanking = document.querySelector('[data-export-ranking]');
    if (exportRanking) {
      const exportUrl = new URL(exportRanking.href);
      exportUrl.searchParams.set('sort', ranking.elements.sort.value);
      exportRanking.href = exportUrl.toString();
    }
  });
  const flash = document.querySelector('[data-flash]');
  if (flash) {
    const toast = document.getElementById('flash-toast');
    toast.querySelector('.toast-body').textContent = flash.textContent;
    flash.hidden = true;
    bootstrap.Toast.getOrCreateInstance(toast).show();
  }
})();
