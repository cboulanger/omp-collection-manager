{**
 * templates/chapter.tpl
 *
 * Chapter author's page: progress, current task, upload, shared reviews.
 *}
{include file="frontend/components/header.tpl" pageTitleTranslated=$chapterTitle}
{include file=$ocmStyles}
<style>{literal}
.ocm-chapter .ocm-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:4px;margin:18px 0}
.ocm-chapter .ocm-steps div{font-size:12px;text-align:center;color:var(--ocm-mute)}
.ocm-chapter .ocm-steps div::before{content:"";display:block;height:6px;border-radius:3px;background:var(--ocm-line);margin-bottom:6px}
.ocm-chapter .ocm-steps .done::before{background:#2f6b45}.ocm-chapter .ocm-steps .current::before{background:var(--ocm-blue)}.ocm-chapter .ocm-steps .current{color:var(--ocm-ink);font-weight:700}
.ocm-chapter .ocm-task{border:2px solid var(--ocm-blue);border-radius:6px;padding:14px 16px;background:#f4f8fc;margin-bottom:18px}
.ocm-chapter .ocm-task h2{margin:0 0 4px;font-size:18px}
.ocm-chapter .ocm-task.late{border-color:#b3261e;background:#fdf6f4}
.ocm-chapter .ocm-upload{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:12px}
.ocm-chapter .ocm-review{border-top:1px solid var(--ocm-line);padding:12px 0}
.ocm-chapter .ocm-review .ocm-comments{white-space:normal;margin-top:6px}
.ocm-chapter .ocm-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:24px;padding-top:16px;border-top:1px solid var(--ocm-line)}
{/literal}</style>

<div class="page ocm ocm-chapter">
	<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapter.inBook" number=$chapterNumber bookTitle=$bookTitle}{if $volumePageUrl} · <a href="{$volumePageUrl|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.link"}</a>{/if}</p>
	<h1>{$chapterTitle|escape}</h1>
	<p class="ocm-sub">
		<span class="ocm-pill">{$statusLabel|escape}</span>
		{if $deadline} &nbsp;{translate key="plugins.generic.ompCollectionManager.chapter.deadline"}: <strong>{$deadline|escape}</strong>{/if}
	</p>

	<div class="ocm-steps" aria-label="{translate key="plugins.generic.ompCollectionManager.chapter.progress"}">
		{foreach from=$steps item=step}<div class="{$step.state}">{$step.label|escape}</div>{/foreach}
	</div>

	{if $uploaded}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.chapter.upload.done"}</div>{/if}
	{if $error}<div class="ocm-notice err">{$error|escape}</div>{/if}

	<div class="ocm-task{if $overdue} late{/if}">
		<h2>{$taskTitle|escape}</h2>
		<div>{$taskText|escape}</div>
		{if $canUpload}
			<form class="ocm-upload" method="post" enctype="multipart/form-data" action="{url page="ompCollectionManager" op="chapterUpload" path=$chapterKey}">
				{csrf}
				<input type="file" name="chapterFile" id="chapterFile" accept="{$accept|escape}" required>
				<button type="submit" class="ocm-btn pri">{$uploadLabel|escape}</button>
			</form>
		{/if}
	</div>

	{if $reviews}
		<h2>{translate key="plugins.generic.ompCollectionManager.chapter.reviews"}</h2>
		{foreach from=$reviews item=review}
			<div class="ocm-review">
				<strong>{$review.reviewer|escape}</strong>
				<span class="ocm-note">{$review.stage|escape}, {translate key="plugins.generic.ompCollectionManager.chapter.round" round=$review.round} · {$review.date|escape}</span>
				<div class="ocm-comments">{$review.comments|strip_unsafe_html}</div>
			</div>
		{/foreach}
	{/if}

	{if $files}
		<h2>{translate key="plugins.generic.ompCollectionManager.chapter.files"}</h2>
		<table class="ocm-table">
			{foreach from=$files item=file}
				<tr><td>{$file.name|escape}</td><td>{$file.kind|escape}</td><td class="ocm-note">{$file.date|escape}</td></tr>
			{/foreach}
		</table>
	{/if}

	<div class="ocm-actions">
		{if $workflowUrl}<a class="ocm-btn" href="{$workflowUrl|escape}">{translate key="plugins.generic.ompCollectionManager.chapter.openWorkflow"}</a>{/if}
		{if $canDecline}
			<form class="ocm-inline" method="post" action="{url page="ompCollectionManager" op="chapterRespond" path=$chapterKey}">
				{csrf}<input type="hidden" name="response" value="decline">
				<button type="submit" class="ocm-btn red">{translate key="plugins.generic.ompCollectionManager.chapter.decline"}</button>
			</form>
		{elseif $canWithdraw}
			<form class="ocm-inline" method="post" action="{url page="ompCollectionManager" op="chapterRespond" path=$chapterKey}">
				{csrf}<input type="hidden" name="response" value="withdraw">
				<button type="submit" class="ocm-btn red">{translate key="plugins.generic.ompCollectionManager.chapter.withdraw"}</button>
			</form>
		{/if}
	</div>
</div>

{include file="frontend/components/footer.tpl"}
