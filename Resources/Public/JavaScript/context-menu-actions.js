/**
 * Context menu actions of the Fortlet Publisher: publish or remove one page
 * on one target and show the outcome.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';

const route = () => TYPO3.settings.ajaxUrls.fortlet_publisher_page;

const describe = (answer) => {
  const violations = (answer.violations || [])
    .map((violation) => (violation.location ? violation.location + ': ' : '') + violation.message);
  return [answer.message, ...violations].join('\n');
};

const send = async (uid, dataset) => {
  let answer;
  try {
    const response = await new AjaxRequest(route()).post({
      page: uid,
      target: dataset.target,
      action: dataset.action,
    });
    answer = await response.resolve();
  } catch (error) {
    try {
      answer = await error.response.json();
    } catch {
      answer = { success: false, title: 'Fortlet', message: String(error) };
    }
  }
  if (answer.success) {
    Notification.success(answer.title, describe(answer));
  } else {
    Notification.error(answer.title, describe(answer), 0);
  }
  top.document.dispatchEvent(new CustomEvent('typo3:pagetree:refresh'));
};

class ContextMenuActions {
  publishPage(table, uid, dataset) {
    return send(uid, dataset);
  }

  removePage(table, uid, dataset) {
    return send(uid, dataset);
  }
}

export default new ContextMenuActions();
