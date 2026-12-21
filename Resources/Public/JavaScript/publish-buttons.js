/**
 * Publish and Unpublish buttons in the header bar of the edit form of a page,
 * the page module and the list module, and of the edit form of a record.
 */
import Notification from '@typo3/backend/notification.js';
import { sendPageAction, sendRecordAction } from '@dwenzel/fortlet-publisher/page-action.js';
import { openQueueDialog } from '@dwenzel/fortlet-publisher/queue-dialog.js';

/**
 * Whether the edit form on this page has unsaved changes. Other views have no form.
 */
const hasUnsavedChanges = async () => {
  if (document.querySelector('form[name="editform"]') === null) {
    return false;
  }
  const { default: FormEngine } = await import('@typo3/backend/form-engine.js');

  return FormEngine.hasChange();
};

let busy = false;

document.addEventListener('click', async (event) => {
  const queueEntry = event.target.closest('[data-fortlet-queue]');
  if (queueEntry !== null) {
    event.preventDefault();
    if (await hasUnsavedChanges()) {
      Notification.warning(queueEntry.dataset.fortletSaveFirstTitle, queueEntry.dataset.fortletSaveFirst);
      return;
    }
    await openQueueDialog(queueEntry.dataset.fortletPage, queueEntry.dataset.fortletTarget, queueEntry.dataset.fortletQueue);
    return;
  }
  const entry = event.target.closest('[data-fortlet-action]');
  if (entry === null) {
    return;
  }
  event.preventDefault();
  if (busy) {
    return;
  }
  if (await hasUnsavedChanges()) {
    Notification.warning(entry.dataset.fortletSaveFirstTitle, entry.dataset.fortletSaveFirst);
    return;
  }
  busy = true;
  try {
    if (entry.dataset.fortletTable !== undefined) {
      await sendRecordAction(entry.dataset.fortletTable, entry.dataset.fortletUid, entry.dataset.fortletTarget, entry.dataset.fortletAction);
    } else {
      await sendPageAction(entry.dataset.fortletPage, entry.dataset.fortletTarget, entry.dataset.fortletAction);
    }
  } finally {
    busy = false;
  }
  // Show the new state in the buttons; no input can be lost, the form had no unsaved changes.
  window.location.reload();
});
