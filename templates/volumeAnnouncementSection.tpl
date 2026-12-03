{* Settings section "Announcement": the message at the top of the volume page. Included by volumeSettings.tpl. *}
<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.announcement"}</h2>
{if $sent !== null}
	<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.settings.announcement.sent" number=$sent}{if $emailsSuppressed} {translate key="plugins.generic.ompCollectionManager.settings.announcement.suppressed"}{/if}</div>
{/if}
<form method="post" action="{url page="ompCollectionManager" op="saveVolumeSettings"}">
	{csrf}
	<input type="hidden" name="bookId" value="{$bookId|escape}">
	<input type="hidden" name="section" value="announcement">
	<div class="ocm-field">
		<label for="f-body">{translate key="plugins.generic.ompCollectionManager.settings.announcement.body"}</label>
		<textarea class="ocm-in" id="f-body" name="body" rows="5"></textarea>
		<div class="help">{translate key="plugins.generic.ompCollectionManager.settings.announcement.help"}</div>
	</div>
	<div class="ocm-chk"><label><input type="checkbox" name="email" value="1"{if !$recipientCount} disabled{/if}> {translate key="plugins.generic.ompCollectionManager.settings.announcement.email" number=$recipientCount}</label></div>
	<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.announcement.emailHelp"}</p>
	<div class="ocm-foot"><button type="submit" class="ocm-btn pri">{translate key="plugins.generic.ompCollectionManager.settings.announcement.publish"}</button></div>
</form>

{if $announcement}
	<h3>{translate key="plugins.generic.ompCollectionManager.settings.announcement.current"}</h3>
	<div class="ocm-ro"><span class="ocm-note">{$announcement.date|escape}{if $announcement.by} · {$announcement.by|escape}{/if}</span><div style="display:block;white-space:pre-line">{$announcement.body|escape}</div></div>
	{if $olderAnnouncements}
		<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.volumePage.olderAnnouncements" number=$olderAnnouncements|@count}</p>
	{/if}
{/if}
