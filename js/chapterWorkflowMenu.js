/**
 * @file js/chapterWorkflowMenu.js
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @brief Removes the workflow menu entries that only make sense for a book
 *        when the open submission is a hidden chapter submission. The
 *        chapter is reviewed there, but it is published, marketed and
 *        catalogued as part of the book.
 *
 * Expects window.ompCollectionManager.chapterSubmissionIds, set inline by
 * OmpCollectionManagerPlugin::addChapterWorkflowMenu().
 */
(function () {
	if (!window.pkp || !pkp.registry || !pkp.registry.storeExtendFn) {
		return;
	}

	var BOOK_ONLY_GROUPS = ['marketing'];
	var BOOK_ONLY_PUBLICATION_ITEMS = [
		'chapters',
		'publicationFormats',
		'media',
		'catalogEntry',
		'identifiers',
		'license',
	];

	function isChapterSubmission(submission) {
		var ids =
			(window.ompCollectionManager &&
				window.ompCollectionManager.chapterSubmissionIds) ||
			[];
		return !!submission && ids.indexOf(submission.id) !== -1;
	}

	function isBookOnlyPublicationItem(item) {
		// Publication item keys are "publication_{publicationId}_{name}".
		var match = /^publication_\d+_(.+)$/.exec(item.key || '');
		return !!match && BOOK_ONLY_PUBLICATION_ITEMS.indexOf(match[1]) !== -1;
	}

	function prune(items) {
		return items
			.filter(function (item) {
				return !isBookOnlyPublicationItem(item);
			})
			.map(function (item) {
				if (!Array.isArray(item.items)) {
					return item;
				}
				return Object.assign({}, item, {items: prune(item.items)});
			});
	}

	pkp.registry.storeExtendFn(
		'workflow',
		'getMenuItems',
		function (menuItems, args) {
			if (!isChapterSubmission(args && args.submission)) {
				return menuItems;
			}
			return prune(
				menuItems.filter(function (group) {
					return BOOK_ONLY_GROUPS.indexOf(group.key) === -1;
				}),
			);
		},
	);
})();
