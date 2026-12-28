/**
 * Publishes or removes one page on one target, or publishes the site's shared
 * documents from its root page, or publishes or removes the item of one record,
 * through the backend routes, shows the outcome and refreshes the page tree.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';

const describe = (answer) => {
  const violations = (answer.violations || [])
    .map((violation) => (violation.location ? violation.location + ': ' : '') + violation.message);
  return [answer.message, ...violations].join('\n');
};

const send = async (route, body) => {
  let answer;
  try {
    const response = await new AjaxRequest(route).post(body);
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

  return answer.success === true;
};

/**
 * @param {number|string} page uid of the page
 * @param {string} target identifier of the target
 * @param {string} action "publish", "remove" or "shared"
 * @returns {Promise<boolean>} whether the action succeeded
 */
export const sendPageAction = (page, target, action) => send(TYPO3.settings.ajaxUrls.fortlet_publisher_page, { page, target, action });

/**
 * Publishes or removes the independent item of one record on one target.
 *
 * @param {string} table table of the record
 * @param {number|string} uid uid of the record
 * @param {string} target identifier of the target
 * @param {string} action "publish", "remove" or "update"
 * @returns {Promise<boolean>} whether the action succeeded
 */
export const sendRecordAction = (table, uid, target, action) => send(TYPO3.settings.ajaxUrls.fortlet_publisher_record, { table, uid, target, action });
