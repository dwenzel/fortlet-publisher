/**
 * Context menu actions of the Fortlet Publisher: publish or remove one page
 * on one target, or publish the site's shared documents, and show the outcome;
 * or open the dialog to queue a page with its subpages; or publish or remove
 * the item of a record.
 */
import { sendPageAction, sendRecordAction } from '@dwenzel/fortlet-publisher/page-action.js';
import { openQueueDialog } from '@dwenzel/fortlet-publisher/queue-dialog.js';

class ContextMenuActions {
  publishPage(table, uid, dataset) {
    return sendPageAction(uid, dataset.target, dataset.action);
  }

  removePage(table, uid, dataset) {
    return sendPageAction(uid, dataset.target, dataset.action);
  }

  publishShared(table, uid, dataset) {
    return sendPageAction(uid, dataset.target, dataset.action);
  }

  publishTree(table, uid, dataset) {
    return openQueueDialog(uid, dataset.target, dataset.action);
  }

  removeTree(table, uid, dataset) {
    return openQueueDialog(uid, dataset.target, dataset.action);
  }

  publishRecord(table, uid, dataset) {
    return sendRecordAction(table, uid, dataset.target, dataset.action);
  }

  removeRecord(table, uid, dataset) {
    return sendRecordAction(table, uid, dataset.target, dataset.action);
  }
}

export default new ContextMenuActions();
