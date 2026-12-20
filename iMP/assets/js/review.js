/* Sequential, manually initiated analysis. Never sends requests to Google Search from the server. */
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('jmpai-serp-form'), open = document.getElementById('jmpai-google-open');
  if (open && form) open.addEventListener('click', () => {
    if (!form.querySelector('[name=query]').reportValidity()) return;
    const search = new URL('https://www.google.com/search');
    for (const [param, field] of [['q','query'], ['gl','country'], ['hl','language']]) search.searchParams.set(param, form.elements[field].value.trim());
    window.open(search.toString(), '_blank', 'noopener,noreferrer');
  });
  const button = document.getElementById('jmpai-inspect-all');
  if (!button) return;
  const rows = [...document.querySelectorAll('#jmpai-serp-results tbody tr')], progress = document.getElementById('jmpai-inspect-progress');
  button.addEventListener('click', async () => {
    button.disabled = true; let done = 0, success = 0;
    for (const row of rows) {
      const cell = row.querySelector('.jmpai-inspection');
      cell.textContent = 'در حال بررسی…';
      try {
        const body = new URLSearchParams({action:'jmpai_review_inspect',nonce:button.dataset.nonce,url:row.dataset.url});
        const resp = await fetch(JMPAI.ajax_url, {method:'POST', credentials:'same-origin', body});
        const json = await resp.json();
        if (!json.success) throw new Error(json.data?.message || 'بررسی ناموفق');
        const d = json.data;
        cell.textContent = '';
        for (const [name,val] of [['عنوان',d.title],['تعداد H1',d.h1_count],['طول پاراگراف اول',d.first_paragraph_chars],['ALT مفقود',d.missing_alt],['اسکیما',(d.schema_types||[]).join('، ')],['دامنه‌های منابع',(d.external_domains||[]).join('، ')]]) {
          const p = document.createElement('div'); p.textContent = name + ': ' + (val ?? '—'); cell.append(p);
        }
        const details = document.createElement('details'), summary = document.createElement('summary'); summary.textContent='هدینگ‌های مشاهده‌شده'; details.append(summary);
        for (const h of (d.headings || [])) { const p=document.createElement('div');p.textContent=h.tag+': '+h.text;details.append(p); } cell.append(details); success++;
      } catch (e) { cell.textContent = e.message || 'خطای ارتباط'; }
      done++; progress.textContent = done + ' از ' + rows.length + ' بررسی شد؛ موفق: ' + success;
    }
    button.disabled = false;
  });
});
