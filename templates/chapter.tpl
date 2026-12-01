{include file="frontend/components/header.tpl" pageTitleTranslated=$chapterTitle}

<div class="page page_chapter">
	<h1>{$chapterTitle|escape}</h1>
	<p>
		{translate key="plugins.generic.ompCollectionManager.chapter.status"}: {$chapterStatus|escape}
	</p>
	{if $chapterDeadline}
		<p>
			{translate key="plugins.generic.ompCollectionManager.chapter.deadline"}: {$chapterDeadline|escape}
		</p>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
