## Context

`StructurePageMapper` sets `parent` to the Fortlet id of the TYPO3 `pid`. `LinkResolver::path()` builds a page's path from the last slug segments of all pages from the page up to the root, so link paths match the paths the server derives from the parent chain. Both treat folders and spacers like any other page. TYPO3's `SlugHelper` skips spacers and folders when it builds a slug from the parent's slug; all other ancestors keep their segment.

## Goals / Non-Goals

**Goals:**
- Pages below folders and spacers are published below the nearest ancestor that is neither, with paths that match their TYPO3 URL paths.
- Pages that cannot get a parent on the target are refused before sending, with a reason that names the page above that is in the way.
- Parent chain and link paths follow one rule.

**Non-Goals:**
- Publishing shortcuts, backend sections or mount points as pages.
- Checking whether a link target is publishable.
- Respecting "extend to subpages" or start and end times of ancestors.

## Decisions

### One ancestor walk for parent, publishability and path

A small service, `PageChainReader`, reads the rootline of a live default-language page up to the site's root page (one query per level on `pages`, `deleted = 0`, restrictions removed so hidden pages are seen) and returns a `PageChain`: the page and the pages above it with uid, pid, doktype, hidden, title and slug. From it:

- the **parent** is the first ancestor whose doktype is not folder (254) or spacer (199);
- the page is **blocked** by the first ancestor, other than folders and spacers, that is hidden or whose doktype is in `NOT_PUBLISHED_TYPES`;
- the **path** is built from the slug segments of the ancestors that are not folders or spacers.

`StructurePageMapper` uses the parent and the blocking ancestor; `LinkResolver::path()` uses the path. Keeping the rule in one place prevents the two from drifting apart, which would let links point to paths the server does not build.

Alternative considered: `BackendUtility::BEgetRootLine()`. It caches per request and applies workspace overlays, which is not wanted for the live version; a direct query keeps the behaviour explicit and testable.

### Hidden ancestors refuse the page

TYPO3 usually keeps pages below a hidden page reachable at URLs that contain the hidden page's segment. A Fortlet target cannot store such a page without its parent, and publishing the hidden page would publish content the editor took offline. The page is therefore not publishable; the editor can unhide the page above or move the page.

### Reasons

Two new reasons in `NotPublishable`: `hiddenAncestor(title)` and `ancestorType(title)`, with labels such as "The page is below the hidden page "%s"." and "The page is below "%s", whose page type is not published.". The publish action of the context menu and the header buttons is not offered, as for other pages that are not publishable; the reason appears when a publication is requested by other means.

## Risks / Trade-offs

- [Deep trees cost one query per level] → Rootlines are short; the walk runs only when a page is mapped or its actions are shown.
- [A page above becomes hidden after a page below it was published] → The published page stays on the target until removed; the status shows it as published. Removal stays possible because `remove` does not depend on publishability.
- [Moving a folder changes nothing for the target, moving a page out of a folder changes its parent] → Republishing sends the new parent, as for any move.

## Migration Plan

None. Pages below folders were rejected by targets so far, so no published page changes its parent.
