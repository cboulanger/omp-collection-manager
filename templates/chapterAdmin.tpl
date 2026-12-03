{**
 * templates/chapterAdmin.tpl
 *
 * One chapter for the volume editors: authors, deadline, one-click links,
 * history, and the individual invitation to each author.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}

<div class="page ocm ocm-chapter-admin">
	<div class="ocm-head">
		<div>
			<p class="ocm-note"><a href="{url page="ompCollectionManager" op="proposals"}">{translate key="plugins.generic.ompCollectionManager.proposals.title"}</a> · <a href="{$boardUrl|escape}">{$bookTitle|escape}</a></p>
			<h1>{$number}. {$chapterTitle|escape}</h1>
			<span class="ocm-pill tone-{$statusTone|escape}">{$statusLabel|escape}</span>
		</div>
		<div class="ocm-nav">
			{if $previous}<a class="ocm-btn" href="{$previous.url|escape}" title="{$previous.label|escape}">← {translate key="plugins.generic.ompCollectionManager.chapterAdmin.previous"}</a>{/if}
			{if $next}<a class="ocm-btn" href="{$next.url|escape}" title="{$next.label|escape}">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.next"} →</a>{/if}
			{if $workflowUrl}<a class="ocm-btn" href="{$workflowUrl|escape}">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.workflow"}</a>{/if}
		</div>
	</div>

	{if $sent}
		<div class="ocm-notice">{if $sentKind == 'message'}{if $suppressed}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sentMessageSuppressed" name=$sent|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sentMessage" name=$sent|escape}{/if}{elseif $suppressed}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sentSuppressed" name=$sent|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sent" name=$sent|escape}{/if}</div>
	{/if}
	{if $saved}<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.saved.$saved"}</div>{/if}
	{if $error}<div class="ocm-notice err">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.error.$error"}</div>{/if}

	<div class="ocm-cols">
		<div class="ocm-side">
			<section class="ocm-box">
				<h2>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.authors"}</h2>
				{foreach from=$authors item=author}
					<div class="ocm-author">
						<b>{$author.name|escape}</b><br>
						{if $author.email}{$author.email|escape}{else}<span class="ocm-warn">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.blocked.noEmail"}</span>{/if}<br>
						<span class="ocm-note">{if $author.registered}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.registered" date=$author.registered|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.noAccount"}{/if}</span>
					</div>
				{foreachelse}
					<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.noAuthors"}</p>
				{/foreach}
			</section>

			<section class="ocm-box">
				<h2>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadline"}</h2>
				{if $deadline}
					<b>{$deadline|escape}</b>
					<span class="ocm-note">· {if $deadlineOwn}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadlineOwn"}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadlineFollows"}{/if}</span>
				{else}
					<p class="ocm-warn">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.blocked.noDeadline"}</p>
				{/if}
				<details{if !$deadline || $deadlineOwn} open{/if}>
					<summary>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadlineSet"}</summary>
					<form method="post" action="{url page="ompCollectionManager" op="chapterAdminDeadline"}">
						{csrf}<input type="hidden" name="chapterId" value="{$chapterId|escape}">
						<input type="date" name="deadline" value="{$deadlineValue|escape}">
						<button type="submit" class="ocm-btn">{translate key="common.save"}</button>
					</form>
					<p class="ocm-note">{if $volumeDeadline}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadlineHint" deadline=$volumeDeadline|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.deadlineHintNone"}{/if}</p>
				</details>
				{if $reminders}
					<div class="ocm-reminders">
						<form method="post" action="{url page="ompCollectionManager" op="chapterAdminReminders"}">
							{csrf}<input type="hidden" name="chapterId" value="{$chapterId|escape}">
							<input type="hidden" name="paused" value="{if $reminders.paused}0{else}1{/if}">
							<span>{$reminders.text|escape}</span>
							<button type="submit" class="ocm-btn">{if $reminders.paused}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.reminders.resume"}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.reminders.pause"}{/if}</button>
						</form>
						<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.reminders.help"}</p>
					</div>
				{/if}
			</section>

			{foreach from=$authors item=author}
				{if $author.linkUrl}
					<section class="ocm-box">
						<h2>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.link"}{if $authors|@count > 1}: {$author.name|escape}{/if}</h2>
						<input type="text" readonly class="ocm-linkfield" value="{$author.linkUrl|escape}" onfocus="this.select()">
						<button type="button" class="ocm-btn" onclick="navigator.clipboard.writeText(this.previousElementSibling.value); this.textContent='{translate key="plugins.generic.ompCollectionManager.chapterAdmin.copied"|escape:"javascript"}';">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.copy"}</button>
						<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.linkHint"}</p>
					</section>
				{/if}
			{/foreach}

			<section class="ocm-box">
				<h2>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history"}</h2>
				<details class="ocm-record-add"{if $error == 'recordTitle' || $error == 'recordDate' || $error == 'recordEmpty'} open{/if}>
					<summary>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.add"}</summary>
					<form method="post" action="{url page="ompCollectionManager" op="chapterAdminRecord"}" class="ocm-html-form">
						{csrf}<input type="hidden" name="chapterId" value="{$chapterId|escape}">
						<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.hint"}</p>
						<label class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.title"}
							<input type="text" name="title" maxlength="255" required>
						</label>
						<label class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.date"}
							<input type="datetime-local" name="dateEvent" value="{$now|escape}" required>
						</label>
						{if $authors|@count > 1}
							<label class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.author"}
								<select name="chapterUserId"><option value="">—</option>{foreach from=$authors item=author}<option value="{$author.chapterUserId|escape}">{$author.name|escape}</option>{/foreach}</select>
							</label>
						{elseif $authors|@count == 1}
							<input type="hidden" name="chapterUserId" value="{$authors[0].chapterUserId|escape}">
						{/if}
						<div class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.text"}
							<div class="ocm-editor ocm-editor-small" contenteditable="true"></div>
							<input type="hidden" name="body">
						</div>
						<button type="submit" class="ocm-btn">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.record.save"}</button>
					</form>
				</details>
				<ul class="ocm-history">
					{foreach from=$history item=entry}
						<li>
							{if $entry.event == 'record'}
								<details class="ocm-record">
									<summary><span class="ocm-note">{if $entry.date}{$entry.date|escape} {$entry.time|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.noDate"}{/if}</span>
										<b>{$entry.title|escape}</b>{if $entry.who} · {$entry.who|escape}{/if}{if $entry.sender} · {translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.by" name=$entry.sender|escape}{/if}{if $entry.suppressed} · <i>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.suppressed"}</i>{/if}</summary>
									{* Sanitized with PKPString::stripUnsafeHtml in the handler. *}
									<div class="ocm-record-body">{$entry.body}</div>
								</details>
							{else}
							<span class="ocm-note">{if $entry.date}{$entry.date|escape}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.noDate"}{/if}</span>
							{$entry.label|escape}{if $entry.who} · {$entry.who|escape}{/if}{if $entry.sender} · {translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.by" name=$entry.sender|escape}{/if}{if $entry.suppressed} · <i>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.suppressed"}</i>{/if}
							{/if}
						</li>
					{foreachelse}
						<li class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.history.empty"}</li>
					{/foreach}
				</ul>
			</section>
		</div>

		<div class="ocm-main">
			<section class="ocm-box">
				{if $authors|@count > 1}
					<label>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.to"}
						<select onchange="document.querySelectorAll('.ocm-composer').forEach(function (f) { f.hidden = f.dataset.author !== this.value; }, this)">
							{foreach from=$authors item=author name=opts}<option value="{$author.chapterUserId|escape}"{if $selectedAuthor == $author.chapterUserId} selected{/if}>{$author.name|escape}</option>{/foreach}
						</select>
					</label>
				{/if}
				{foreach from=$authors item=author name=composers}
					<form class="ocm-composer ocm-html-form" data-author="{$author.chapterUserId|escape}"{if $author.kind != 'message'} data-link-key="{$author.linkKey|escape}"{/if} method="post" action="{url page="ompCollectionManager" op="chapterAdminSend"}"{if ($selectedAuthor && $selectedAuthor != $author.chapterUserId) || (!$selectedAuthor && !$smarty.foreach.composers.first)} hidden{/if}>
						{csrf}
						<input type="hidden" name="chapterId" value="{$chapterId|escape}">
						<input type="hidden" name="chapterUserId" value="{$author.chapterUserId|escape}">
						<input type="hidden" name="kind" value="{$author.kind|escape}">
						<h2>{if $author.kind == 'message'}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.message"}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.invitation"}{/if}</h2>
						<p><b>{translate key="plugins.generic.ompCollectionManager.chapterAdmin.to"}:</b> {$author.name|escape}{if $author.email} &lt;{$author.email|escape}&gt;{/if}</p>
						<label class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.subject"}
							<input type="text" name="subject" value="{$author.subject|escape}" maxlength="255" required>
						</label>
						<div class="ocm-field">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.text"}
							{* Sanitized template HTML, filled in for this author. *}
							<div class="ocm-editor" contenteditable="true">{$author.html}</div>
							<input type="hidden" name="body">
						</div>
						<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.textHint"}
							<a href="{$author.switchUrl|escape}">{if $author.kind == 'message'}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.switchToInvitation"}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.switchToMessage"}{/if}</a></p>
						{if $author.blocked}
							<p class="ocm-warn">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.blocked.`$author.blocked`"}</p>
						{/if}
						<div class="ocm-actions">
							<button type="submit" class="ocm-btn pri"{if $author.blocked} disabled{/if}>{if $author.kind == 'message'}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sendMessage"}{elseif $author.invitedBefore}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.sendAgain"}{else}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.send"}{/if}</button>
							{if $next && $author.kind != 'message'}<label><input type="checkbox" name="next" value="1" checked> {translate key="plugins.generic.ompCollectionManager.chapterAdmin.thenNext"}</label>{/if}
						</div>
					</form>
				{foreachelse}
					<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.chapterAdmin.noAuthors"}</p>
				{/foreach}
			</section>
		</div>
	</div>
</div>

{capture assign="linkMissingText"}{translate key="plugins.generic.ompCollectionManager.chapterAdmin.error.linkMissing"}{/capture}
<script>
	// Enter starts a new paragraph rather than a <div>.
	try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { }
	// The formatted text boxes post their HTML through a hidden field. An
	// invitation without the author's own link is stopped here, before the
	// text could be lost to a refused send.
	var ocmLinkMissing = '{$linkMissingText|escape:"javascript"}';
	// Listen on the document: OMP's page framework redraws the page after
	// loading, which drops listeners attached to the forms themselves.
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form.matches || !form.matches('.ocm-chapter-admin .ocm-html-form')) {
			return;
		}
		var editor = form.querySelector('.ocm-editor');
		var key = form.dataset.linkKey;
		if (editor && key && !Array.prototype.some.call(editor.querySelectorAll('a[href]'), function (a) { return a.getAttribute('href').indexOf(key) !== -1; })) {
			event.preventDefault();
			window.alert(ocmLinkMissing);
			return;
		}
		form.querySelector('input[name="body"]').value = editor ? editor.innerHTML : '';
	}, true);
</script>

{/block}
