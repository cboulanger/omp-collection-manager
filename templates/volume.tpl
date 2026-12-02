{**
 * templates/volume.tpl
 *
 * Chapters board of a volume: every chapter, placed by its contribution and
 * review tracks, with the next step for the editors.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$bookTitle}
{include file=$ocmStyles}
<style>{literal}
.ocm-volume .ocm-head{display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:flex-end;border-bottom:2px solid var(--ocm-navy);padding-bottom:12px;margin-bottom:16px}
.ocm-volume .ocm-board{display:grid;grid-template-columns:repeat(5,minmax(180px,1fr));gap:10px;overflow-x:auto;padding-bottom:6px;width:min(1240px,calc(100vw - 32px));position:relative;z-index:1;left:50%;transform:translateX(-50%)}
.ocm-volume .ocm-card .ocm-pill{white-space:normal}
.ocm-volume .ocm-col{background:var(--ocm-soft);border-radius:6px;padding:8px;display:flex;flex-direction:column;gap:8px;min-width:0}
.ocm-volume .ocm-col>h2{font-size:13px;margin:2px 2px 0;display:flex;justify-content:space-between;color:#3b4554}
.ocm-volume .ocm-card{background:#fff;border:1px solid #d6dbe2;border-radius:5px;padding:9px;font-size:13px;line-height:1.35}
.ocm-volume .ocm-card.late{border-left:4px solid #b3261e}
.ocm-volume .ocm-card .t{font-weight:600;margin-bottom:3px;overflow-wrap:anywhere}
.ocm-volume .ocm-card .m{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:7px}
.ocm-volume .ocm-dots{display:inline-flex;gap:3px}.ocm-volume .ocm-dots i{width:9px;height:9px;border-radius:50%;background:#c9ced6}.ocm-volume .ocm-dots i.d{background:#2f6b45}.ocm-volume .ocm-dots i.a{background:#e0b04c}
.ocm-volume .ocm-card a{font-weight:600}
.ocm-volume .ocm-empty{color:var(--ocm-mute);font-size:13px;padding:4px}
.ocm-volume .ocm-link{font-size:12px;overflow-wrap:anywhere;color:var(--ocm-mute)}
{/literal}</style>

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

	{if $rolledUp}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.board.rolledUp" number=$rolledUp}</div>
	{elseif $isRolledUp}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.board.complete"}</div>{/if}

	<div class="ocm-board">
		{foreach from=$columns item=column}
			<section class="ocm-col">
				<h2>{$column.label|escape}<span>{$column.cards|@count}</span></h2>
				{foreach from=$column.cards item=card}
					<div class="ocm-card{if $card.overdue} late{/if}">
						<div class="t">{$card.number}. {if $card.workflowUrl}<a href="{$card.workflowUrl|escape}">{$card.title|escape}</a>{else}{$card.title|escape}{/if}</div>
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

{include file="frontend/components/footer.tpl"}
