/**
 * The publishing module: its buttons open the queue dialog for the selected page with its
 * subpages, for the pages the filter lists, or for the records it lists; publish or remove one
 * page through the page action route, and publish, update or remove the item of one record
 * through the record action route. The usage of a record opens the list of the pages that use
 * it. After a job is queued, and while listed pages are queued, the list is reloaded when the
 * pending jobs change. A reload keeps the scroll position.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Modal from '@typo3/backend/modal.js';
import Notification from '@typo3/backend/notification.js';
import Severity from '@typo3/backend/severity.js';
import { openQueueDialog } from '@dwenzel/fortlet-publisher/queue-dialog.js';
import { sendPageAction, sendRecordAction } from '@dwenzel/fortlet-publisher/page-action.js';

const REFRESH = 10000;
const SCROLL = 'fortlet-publisher-module-scroll';

const reload = () => {
  window.sessionStorage.setItem(SCROLL, String(window.scrollY || document.scrollingElement?.scrollTop || 0));
  window.location.reload();
};

const restoreScroll = () => {
  const stored = window.sessionStorage.getItem(SCROLL);
  if (stored !== null) {
    window.sessionStorage.removeItem(SCROLL);
    window.scrollTo(0, Number(stored));
  }
};
restoreScroll();

const pageAction = async (button) => {
  const { fortletPageAction: action, page, target } = button.dataset;
  button.disabled = true;
  await sendPageAction(page, target, action);
  reload();
};

const recordAction = async (button) => {
  const { fortletRecordAction: action, table, uid, target } = button.dataset;
  button.disabled = true;
  await sendRecordAction(table, uid, target, action);
  reload();
};

const confirmRemoval = (button, act = pageAction) => {
  const { confirmTitle, confirmText, confirmBlocked, confirmOk, confirmCancel } = button.dataset;
  const cancel = { text: confirmCancel, active: true, btnClass: 'btn-default', name: 'cancel', trigger: (event, modal) => modal.hideModal() };
  if (confirmBlocked) {
    Modal.confirm(confirmTitle, confirmBlocked, Severity.warning, [cancel]);
    return;
  }
  Modal.confirm(confirmTitle, confirmText, Severity.warning, [
    cancel,
    {
      text: confirmOk,
      btnClass: 'btn-warning',
      name: 'ok',
      trigger: (event, modal) => {
        modal.hideModal();
        act(button);
      },
    },
  ]);
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-fortlet-page-action]');
  if (!button) {
    return;
  }
  event.preventDefault();
  if (button.dataset.fortletPageAction === 'remove') {
    confirmRemoval(button);
  } else {
    pageAction(button);
  }
});

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-fortlet-record-action]');
  if (!button) {
    return;
  }
  event.preventDefault();
  if (button.dataset.fortletRecordAction === 'remove') {
    confirmRemoval(button, recordAction);
  } else {
    recordAction(button);
  }
});

const label = (key, ...values) => {
  let index = 0;
  return (TYPO3.lang[key] || key)
    .replace(/%(\d)\$[sd]/g, (match, position) => String(values[Number(position) - 1]))
    .replace(/%[sd]/g, () => String(values[index++]));
};

const element = (tag, className, text) => {
  const node = document.createElement(tag);
  if (className) {
    node.className = className;
  }
  if (text !== undefined) {
    node.textContent = text;
  }
  return node;
};

const readUsage = async (table, uid, target, page) => {
  try {
    const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.fortlet_publisher_usage)
      .withQueryArguments({ table, uid, target, page })
      .get();
    return await response.resolve();
  } catch {
    return null;
  }
};

/**
 * The pages that use a record, published first, paged by the route; each links to the page in
 * this module.
 */
const renderUsage = (content, answer, show) => {
  content.replaceChildren();
  content.append(element('p', '', label('module.usage.summary', answer.total, answer.published, answer.target)));
  const list = element('ul', 'list-unstyled mb-2');
  answer.pages.forEach((page) => {
    const item = element('li', 'mb-2');
    const link = element('a', '', page.title);
    link.href = page.url;
    item.append(link, element('div', 'text-body-secondary small', page.path), element('div', 'small', page.stateText));
    list.append(item);
  });
  content.append(list);
  if (answer.notShown > 0) {
    content.append(element('p', 'text-body-secondary', label('module.usage.notShown', answer.notShown)));
  }
  if (answer.pageCount > 1) {
    const nav = element('div', 'd-flex align-items-center gap-2');
    const previous = element('button', 'btn btn-default btn-sm', label('module.usage.previous'));
    previous.type = 'button';
    previous.disabled = answer.page <= 1;
    previous.addEventListener('click', () => show(answer.page - 1));
    const next = element('button', 'btn btn-default btn-sm', label('module.usage.next'));
    next.type = 'button';
    next.disabled = answer.page >= answer.pageCount;
    next.addEventListener('click', () => show(answer.page + 1));
    nav.append(previous, element('span', '', label('module.usage.page', answer.page, answer.pageCount)), next);
    content.append(nav);
  }
};

const openUsage = async (button) => {
  const { table, uid, target } = button.dataset;
  const first = await readUsage(table, uid, target, 1);
  if (!first || !Array.isArray(first.pages)) {
    Notification.error('Fortlet', label('module.usage.failed'), 0);
    return;
  }
  const content = element('div', 'fortlet-usage-dialog');
  const show = async (page) => {
    const answer = page === first.page ? first : await readUsage(table, uid, target, page);
    if (answer && Array.isArray(answer.pages)) {
      renderUsage(content, answer, show);
    }
  };
  renderUsage(content, first, show);
  Modal.advanced({
    title: label('module.usage.title', first.title),
    content,
    size: Modal.sizes.medium,
    buttons: [{ text: label('module.usage.close'), btnClass: 'btn-default', name: 'close', trigger: (event, modal) => modal.hideModal() }],
  });
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-fortlet-usage]');
  if (!button) {
    return;
  }
  event.preventDefault();
  openUsage(button);
});

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-fortlet-module-action]');
  if (!button) {
    return;
  }
  event.preventDefault();
  const { fortletModuleAction: action, page, target, depth, language, states } = button.dataset;
  if (action === 'listed') {
    openQueueDialog(page, target, 'publish', { listed: { depth, language, states } });
  } else if (action === 'records') {
    openQueueDialog(page, target, 'publish', { records: { states } });
  } else {
    openQueueDialog(page, target, action, { depth });
  }
});

top.document.addEventListener('fortlet:queue:changed', reload, { once: true });

const pendingJobs = async () => {
  try {
    const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.fortlet_publisher_queue).post({ action: 'jobs' });
    const answer = await response.resolve();
    return answer.success ? answer.pending : null;
  } catch {
    return null;
  }
};

const list = document.querySelector('[data-fortlet-module-list]');
if (list && Number(list.dataset.queued) > 0) {
  pendingJobs().then((initial) => {
    if (initial === null) {
      return;
    }
    const timer = window.setInterval(async () => {
      const pending = await pendingJobs();
      if (pending !== null && pending !== initial) {
        window.clearInterval(timer);
        reload();
      }
    }, REFRESH);
  });
}
