{**
 * templates/volume.tpl
 *
 * Chapters board of a volume: every chapter, placed by its contribution and
 * review tracks, with the next step for the editors.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}

<div class="page ocm ocm-volume">
	<div class="ocm-head">
		<div>
			<p class="ocm-note"><a href="{url page="ompCollectionManager" op="proposals"}">{translate key="plugins.generic.ompCollectionManager.proposals.title"}</a> · {$phaseLabel|escape}</p>
			<h1>{$bookTitle|escape}</h1>
			<p class="ocm-sub" style="margin:0">{translate key="plugins.generic.ompCollectionManager.board.summary" chapters=$chapterCount open=$blockerCount}{if $deadlineDefault} · {translate key="plugins.generic.ompCollectionManager.board.deadline" deadline=$deadlineDefault}{/if}</p>
		</div>
		<div>
			<a class="ocm-btn" href="{$bookWorkflowUrl|escape}">{translate key="plugins.generic.ompCollectionManager.board.bookWorkflow"}</a>
			{if $uninvitedCount}
				<form class="ocm-inline" method="post" action="{url page="ompCollectionManager" op="send"}">
					{csrf}<input type="hidden" name="proposalId" value="{$proposalId|escape}">
					<button type="submit" class="ocm-btn">{translate key="plugins.generic.ompCollectionManager.board.invite" number=$uninvitedCount}</button>
				</form>
			{/if}
			{if $canRollUp}
				<form class="ocm-inline" method="post" action="{url page="ompCollectionManager" op="rollUp"}">
					{csrf}<input type="hidden" name="submissionId" value="{$bookSubmissionId|escape}">
					<button type="submit" class="ocm-btn pri">{translate key="plugins.generic.ompCollectionManager.board.rollUp"}</button>
				</form>
			{/if}
		</div>
	</div>

	{include file=$volumeTabs}

	{if $noteSaved}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.board.noteSaved"}</div>{/if}
	{if $invitationNote !== null}
		<details class="ocm-invitation-note"{if $invitationNote === ''} open{/if}>
			<summary>{translate key="plugins.generic.ompCollectionManager.board.note"}</summary>
			<form method="post" action="{url page="ompCollectionManager" op="invitationNote"}">
				{csrf}<input type="hidden" name="proposalId" value="{$proposalId|escape}">
				<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.board.noteHint"}</p>
				<textarea name="note" rows="6" maxlength="5000">{$invitationNote|escape}</textarea>
				<button type="submit" class="ocm-btn">{translate key="common.save"}</button>
			</form>
		</details>
	{/if}

	{if $rolledUp}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.board.rolledUp" number=$rolledUp}</div>
	{elseif $isRolledUp}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.board.complete"}</div>{/if}

	<div class="ocm-board">
		{foreach from=$columns item=column}
			<section class="ocm-col">
				<h2>{$column.label|escape}<span>{$column.cards|@count}</span></h2>
				{foreach from=$column.cards item=card}
					<div class="ocm-card{if $card.overdue} late{/if}">
						<div class="t">{$card.number}. <a href="{$card.adminUrl|escape}">{$card.title|escape}</a></div>
						<span class="ocm-note">{$card.author|escape}</span>
						<div class="m">
							<span class="ocm-pill tone-{$card.tone}">{$card.label|escape}</span>
							{if $card.due}<span class="ocm-note">{$card.due|escape}</span>{/if}
							{if $card.reviewsAssigned}
								<span class="ocm-dots" title="{translate key="plugins.generic.ompCollectionManager.board.reviews" done=$card.reviewsCompleted total=$card.reviewsAssigned}">{section name=d loop=$card.reviewsCompleted}<i class="d"></i>{/section}{section name=a loop=$card.reviewsAccepted}<i class="a"></i>{/section}{section name=p loop=$card.reviewsAssigned-$card.reviewsCompleted-$card.reviewsAccepted}<i></i>{/section}</span>
							{/if}
							{if $card.rolledUp}<span class="ocm-note">{translate key="plugins.generic.ompCollectionManager.board.inBook"}</span>{/if}
						</div>
						{if $card.linkUrl}<div class="ocm-link"><a href="{$card.linkUrl|escape}" title="{$card.linkUrl|escape}">{translate key="plugins.generic.ompCollectionManager.board.link"}</a></div>{/if}
					</div>
				{foreachelse}
					<div class="ocm-empty">—</div>
				{/foreach}
			</section>
		{/foreach}
	</div>
</div>

{/block}
