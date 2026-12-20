/**
 * Dialog to queue publishing or removing a page with its subpages on one target:
 * the editor chooses the depth and sees how many pages the job covers and how many
 * are left out, by reason. Confirming queues the job; nothing is sent to the target.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Modal from '@typo3/backend/modal.js';
import Notification from '@typo3/backend/notification.js';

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

/**
 * Tells the toolbar item and the page tree that the queue changed.
 */
export const queueChanged = () => {
  top.document.dispatchEvent(new CustomEvent('fortlet:queue:changed'));
  top.document.dispatchEvent(new CustomEvent('typo3:pagetree:refresh'));
};

/**
 * @param {number|string} page uid of the page
 * @param {string} target identifier of the target
 * @param {string} kind "publish" or "remove"
 */
let opening = false;

export const openQueueDialog = async (page, target, kind) => {
  // Counting a large tree takes a moment; a second click must not open a second dialog.
  if (opening) {
    return;
  }
  opening = true;
  let counted;
  try {
    counted = await post({ action: 'count', page, target, kind });
  } finally {
    opening = false;
  }
  if (!counted.success) {
    Notification.error(counted.title, counted.message, 0);
    return;
  }
  const { labels, depths } = counted;

  const content = element('div', 'fortlet-queue-dialog');
  const field = element('div', 'form-group');
  const select = element('select', 'form-select');
  select.id = 'fortlet-queue-depth';
  const label = element('label', 'form-label', labels.depth);
  label.htmlFor = select.id;
  depths.forEach((option, index) => {
    const entry = element('option', '', option.label + ' (' + option.summary + ')');
    entry.value = String(option.depth);
    entry.selected = index === depths.length - 1;
    select.append(entry);
  });
  field.append(label, select);
  const leftOut = element('div', 'mt-3');
  content.append(field, leftOut);

  const showLeftOut = () => {
    const option = depths.find((candidate) => String(candidate.depth) === select.value);
    leftOut.replaceChildren();
    if (!option || option.leftOut.length === 0) {
      return;
    }
    leftOut.append(element('p', 'mb-1', labels.leftOut));
    const list = element('ul', 'mb-0');
    option.leftOut.forEach((reason) => list.append(element('li', '', reason.label + ': ' + reason.count)));
    leftOut.append(list);
  };
  select.addEventListener('change', showLeftOut);
  showLeftOut();

  Modal.advanced({
    title: labels.title,
    content,
    size: Modal.sizes.small,
    buttons: [
      {
        text: labels.cancel,
        btnClass: 'btn-default',
        name: 'cancel',
        trigger: (event, modal) => modal.hideModal(),
      },
      {
        text: labels.queue,
        btnClass: kind === 'remove' ? 'btn-warning' : 'btn-primary',
        name: 'queue',
        trigger: async (event, modal) => {
          modal.hideModal();
          const answer = await post({ action: 'enqueue', page, target, kind, depth: select.value });
          if (answer.success) {
            Notification.success(answer.title, answer.message);
          } else {
            Notification.error(answer.title, answer.message, 0);
          }
          queueChanged();
        },
      },
    ],
  });
};
