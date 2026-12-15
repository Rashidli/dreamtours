/*
 * Repeatable rows in admin forms (hotels, flights, ports, cabins…).
 *  <div id="x" class="tf-repeat" data-next="N">rows with [data-repeater-row]</div>
 *  <template id="x-tpl">one row, "__i__" where the row index goes</template>
 *  <button data-repeater-add="x">  ·  in a row: [data-repeater-remove] [data-repeater-up] [data-repeater-down]
 * Rows are posted in screen order, so moving a row changes its order when saved.
 */
(function () {
  const touched = (el) => {
    // Tell the form's "unsaved changes" watcher that something changed.
    const form = el.closest('form') || document.getElementById('tour-main-form');
    const field = form?.querySelector('input[type=hidden]:not([name=_token]):not([name=_method])') || form?.querySelector('input');
    field?.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const refresh = (box) => {
    if (!box) return;
    const rows = box.querySelectorAll(':scope > [data-repeater-row]');
    box.classList.toggle('has-rows', rows.length > 0);
    rows.forEach((row, n) => { const label = row.querySelector('.tf-order'); if (label) label.textContent = box.id === 'tf-cruise-days' ? 'Day ' + (n + 1) : (n + 1) + '.'; });
  };
  document.addEventListener('click', (e) => {
    const add = e.target.closest('[data-repeater-add]');
    if (add) {
      const box = document.getElementById(add.dataset.repeaterAdd);
      const tpl = document.getElementById(add.dataset.repeaterAdd + '-tpl');
      if (!box || !tpl) return;
      const i = Number(box.dataset.next || 0);
      box.dataset.next = String(i + 1);
      box.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__i__', String(i)));
      refresh(box);
      box.lastElementChild?.querySelector('input:not([type=hidden]), select, textarea')?.focus();
      touched(box);
      return;
    }
    const row = e.target.closest('[data-repeater-row]');
    if (!row) return;
    const box = row.parentElement;
    if (e.target.closest('[data-repeater-remove]')) { row.remove(); refresh(box); touched(box); }
    else if (e.target.closest('[data-repeater-up]') && row.previousElementSibling) { box.insertBefore(row, row.previousElementSibling); refresh(box); touched(box); }
    else if (e.target.closest('[data-repeater-down]') && row.nextElementSibling) { box.insertBefore(row.nextElementSibling, row); refresh(box); touched(box); }
  });
  document.querySelectorAll('.tf-repeat').forEach(refresh);
})();
