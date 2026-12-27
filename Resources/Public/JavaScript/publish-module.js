/**
 * The publishing module: its buttons open the queue dialog for the selected page with its
 * subpages, or for the pages the filter lists, and publish or remove one page through the page
 * action route. After a job is queued, and while listed pages are queued, the list is reloaded
 * when the pending jobs change. A reload keeps the scroll position.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Modal from '@typo3/backend/modal.js';
import Severity from '@typo3/backend/severity.js';
import { openQueueDialog } from '@dwenzel/fortlet-publisher/queue-dialog.js';
import { sendPageAction } from '@dwenzel/fortlet-publisher/page-action.js';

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

const confirmRemoval = (button) => {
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
        pageAction(button);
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
  const button = event.target.closest('[data-fortlet-module-action]');
  if (!button) {
    return;
  }
  event.preventDefault();
  const { fortletModuleAction: action, page, target, depth, language, states } = button.dataset;
  if (action === 'listed') {
    openQueueDialog(page, target, 'publish', { listed: { depth, language, states } });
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
