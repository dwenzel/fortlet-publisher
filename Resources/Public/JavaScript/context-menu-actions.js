/**
 * Context menu actions of the Fortlet Publisher: publish or remove one page
 * on one target, or publish the site's shared documents, and show the outcome.
 */
import { sendPageAction } from '@dwenzel/fortlet-publisher/page-action.js';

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
}

export default new ContextMenuActions();
