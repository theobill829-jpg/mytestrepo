document.addEventListener('submit', (e) => {
  const question = e.target.dataset.confirm;
  if (question && !confirm(question)) e.preventDefault();
});

for (const form of document.querySelectorAll('[data-autosubmit]')) {
  form.querySelector('button').hidden = true;
  form.addEventListener('change', () => form.requestSubmit());
}

const template = document.getElementById('template');
template?.addEventListener('change', () => {
  const { subject = '', body = '' } = template.selectedOptions[0].dataset;
  template.form.elements.subject.value = subject;
  template.form.elements.body.value = body;
});

const board = document.querySelector('.board');
if (board) {
  const csrf = document.querySelector('meta[name=csrf]').content;
  const status = document.getElementById('board-status');
  let dragged;

  const place = (card, stage) => {
    board.querySelector(`[data-stage="${stage}"] .cards`).prepend(card);
    card.querySelector('select').value = stage;
    for (const column of board.children) column.querySelector('.count').textContent = column.querySelectorAll('article').length;
  };
  const move = async (card, stage) => {
    const from = card.closest('[data-stage]').dataset.stage;
    if (from === stage) return;
    place(card, stage);
    const name = card.querySelector('a').textContent;
    try {
      const res = await fetch(`/admin/applications/${card.dataset.id}/stage`, {
        method: 'POST', headers: { 'x-csrf-token': csrf }, body: new URLSearchParams({ stage }), redirect: 'error',
      });
      if (!res.ok) throw new Error(res.status);
      status.textContent = `${name} moved.`;
    } catch {
      place(card, from);
      status.textContent = `${name} was not moved. Reload the page and try again.`;
    }
  };

  board.addEventListener('change', (e) => move(e.target.closest('article'), e.target.value));
  board.addEventListener('dragstart', (e) => { dragged = e.target.closest('article'); e.dataTransfer.effectAllowed = 'move'; });
  board.addEventListener('dragover', (e) => {
    const column = e.target.closest('[data-stage]');
    for (const c of board.children) c.classList.toggle('over', c === column);
    if (column && dragged) e.preventDefault();
  });
  board.addEventListener('dragend', () => { dragged = null; for (const c of board.children) c.classList.remove('over'); });
  board.addEventListener('drop', (e) => {
    const column = e.target.closest('[data-stage]');
    if (column && dragged) { e.preventDefault(); move(dragged, column.dataset.stage); }
  });
}
