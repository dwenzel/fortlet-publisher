/**
 * Dialog to queue publishing or removing a page with its subpages on one target:
 * the editor chooses the depth and sees how many pages the job covers and how many
 * are left out, by reason. When pages above are not on the target, it names them and
 * offers to include them. Confirming queues the job; nothing is sent to the target.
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

let opening = false;

/**
 * @param {number|string} page uid of the page
 * @param {string} target identifier of the target
 * @param {string} kind "publish" or "remove"
 * @param {object} options `depth`: the depth to preselect; `listed`: the publishing module's
 *   filter (`depth`, `language`, `states`), to queue exactly the pages it lists instead of the
 *   page with its subpages; `records`: the filter's `states`, to queue the records of `own`
 *   entries the module lists for the page or folder
 */
export const openQueueDialog = async (page, target, kind, options = {}) => {
  // Counting a large tree takes a moment; a second click must not open a second dialog.
  if (opening) {
    return;
  }
  opening = true;
  const listed = options.listed ?? null;
  const records = options.records ?? null;
  const request = records
    ? { action: 'countRecords', page, target, states: records.states }
    : listed
      ? { action: 'countListed', page, target, depth: listed.depth, language: listed.language, states: listed.states }
      : { action: 'count', page, target, kind };
  let counted;
  try {
    counted = await post(request);
  } finally {
    opening = false;
  }
  if (!counted.success) {
    Notification.error(counted.title, counted.message, 0);
    return;
  }
  const { labels, depths, above } = counted;

  const content = element('div', 'fortlet-queue-dialog');
  const field = element('div', 'form-group');
  const select = element('select', 'form-select');
  select.id = 'fortlet-queue-depth';
  const label = element('label', 'form-label', labels.depth);
  label.htmlFor = select.id;
  const preselected = options.depth !== undefined && depths.some((option) => String(option.depth) === String(options.depth))
    ? String(options.depth)
    : String(depths[depths.length - 1].depth);
  depths.forEach((option) => {
    const entry = element('option', '', option.label + ' (' + option.summary + ')');
    entry.value = String(option.depth);
    entry.selected = entry.value === preselected;
    select.append(entry);
  });
  if (listed || records) {
    // one choice only: the listed pages or records
    select.disabled = true;
  }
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

  let includeAbove = null;
  if (above) {
    const note = element('div', 'alert alert-warning mt-3 mb-0');
    note.append(element('p', 'mb-1', above.note));
    const list = element('ul', 'mb-1');
    above.pages.forEach((page) => list.append(element('li', '', page.reason ? page.title + ': ' + page.reason : page.title)));
    note.append(list);
    if (above.include) {
      const check = element('div', 'form-check');
      includeAbove = element('input', 'form-check-input');
      includeAbove.type = 'checkbox';
      includeAbove.id = 'fortlet-queue-above';
      const checkLabel = element('label', 'form-check-label', above.include);
      checkLabel.htmlFor = includeAbove.id;
      check.append(includeAbove, checkLabel);
      note.append(check);
    } else {
      note.append(element('p', 'mb-0', above.blocked));
    }
    content.append(note);
  }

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
          const body = records
            ? { action: 'enqueueRecords', page, target, states: records.states }
            : listed
              ? { action: 'enqueueListed', page, target, depth: listed.depth, language: listed.language, states: listed.states }
              : { action: 'enqueue', page, target, kind, depth: select.value };
          if (includeAbove && includeAbove.checked) {
            body.above = '1';
          }
          const answer = await post(body);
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
