/**
 * The publishing module: its buttons open the queue dialog for the selected page with its
 * subpages, or for the pages the filter lists. After a job is queued, and while listed pages
 * are queued, the list is reloaded when the pending jobs change.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import { openQueueDialog } from '@dwenzel/fortlet-publisher/queue-dialog.js';

const REFRESH = 10000;

const reload = () => window.location.reload();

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
