/**
 * The toolbar item with the publishing jobs: draws the list from the queue route,
 * refreshes it every 10 seconds while a job has queued entries, and on request of
 * the dialog. Jobs can be cancelled from the list.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';

const REFRESH = 10000;
const route = () => TYPO3.settings.ajaxUrls.fortlet_publisher_queue;

const post = async (body) => {
  try {
    const response = await new AjaxRequest(route()).post(body);
    return await response.resolve();
  } catch (error) {
    try {
      return await error.response.json();
    } catch {
      return { success: false, title: 'Fortlet', message: String(error) };
    }
  }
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

let timer = null;

const draw = (container, jobs) => {
  container.replaceChildren();
  if (jobs.length === 0) {
    container.append(element('p', 'dropdown-text px-3', container.dataset.labelNone));
    return;
  }
  jobs.forEach((job) => {
    const entry = element('div', 'dropdown-text px-3 py-1');
    entry.append(element('strong', '', job.title));
    entry.append(element('div', 'text-body-secondary', [job.depth, job.progress, ...job.details, job.state].join(' · ')));
    if (job.failures.length > 0) {
      const list = element('ul', 'mb-0 small');
      job.failures.forEach((failure) => list.append(element('li', '', failure.page + ': ' + failure.reason)));
      if (job.moreFailures) {
        list.append(element('li', '', job.moreFailures));
      }
      entry.append(list);
    }
    if (job.cancellable) {
      const cancel = element('button', 'btn btn-sm btn-default mt-1', container.dataset.labelCancel);
      cancel.type = 'button';
      cancel.addEventListener('click', async (event) => {
        event.preventDefault();
        event.stopPropagation();
        const answer = await post({ action: 'cancel', job: job.uid });
        if (answer.success) {
          Notification.success(answer.title, answer.message);
        } else {
          Notification.error(answer.title, answer.message, 0);
        }
        refresh();
        top.document.dispatchEvent(new CustomEvent('typo3:pagetree:refresh'));
      });
      entry.append(cancel);
    }
    container.append(entry, element('hr', 'dropdown-divider'));
  });
};

const refresh = async () => {
  const container = document.getElementById('fortlet-queue-jobs');
  const badge = document.getElementById('fortlet-queue-badge');
  if (container === null) {
    return;
  }
  clearTimeout(timer);
  const answer = await post({ action: 'jobs' });
  if (!answer.success) {
    return;
  }
  draw(container, answer.jobs);
  if (badge !== null) {
    badge.textContent = String(answer.pending);
    badge.classList.toggle('hidden', answer.pending === 0);
  }
  if (answer.pending > 0) {
    timer = setTimeout(refresh, REFRESH);
  }
};

document.addEventListener('fortlet:queue:changed', refresh);
refresh();
