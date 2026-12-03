{**
 * templates/volumeSettings.tpl
 *
 * "Settings" tab of a volume: what the volume page shows to chapter authors.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="page ocm">
	<p class="ocm-note"><a href="{$proposalsUrl|escape}">{translate key="plugins.generic.ompCollectionManager.proposals.title"}</a> · {$phaseLabel|escape}</p>
	<h1>{$bookTitle|escape}</h1>
	{include file=$volumeTabs}

	<div class="ocm-set">
		<nav class="ocm-subnav">
			{foreach from=$sections item=item}<a href="{$item.url|escape}"{if $item.key == $section} class="on" aria-current="page"{/if}>{$item.label|escape}</a>{/foreach}
		</nav>

		<div class="ocm-panel">
			{if $saved}
				<div class="ocm-notice ok">{translate key="plugins.generic.ompCollectionManager.settings.saved"}{if $moved} {translate key="plugins.generic.ompCollectionManager.settings.timeline.moved" number=$moved}{/if}</div>
			{/if}
			{if $error}<div class="ocm-notice err">{$error|escape}</div>{/if}

			{if $section == 'book'}
				<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.book"}</h2>
				<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.book.intro"}</p>
				<div class="ocm-ro">
					<div><b>{translate key="plugins.generic.ompCollectionManager.settings.book.title"}</b><span>{$bookTitle|escape}</span></div>
					<div><b>{translate key="plugins.generic.ompCollectionManager.settings.book.series"}</b><span>{$series|default:"—"|escape}</span></div>
					<div><b>{translate key="plugins.generic.ompCollectionManager.volumePage.editors"}</b><span>{foreach from=$editors item=editor name=ed}{$editor.name|escape}{if !$smarty.foreach.ed.last}, {/if}{foreachelse}—{/foreach}</span></div>
					<div><b>{translate key="plugins.generic.ompCollectionManager.volumePage.abstract"}</b><span>{$abstractText|truncate:400|default:"—"|escape}</span></div>
					<div><b>{translate key="plugins.generic.ompCollectionManager.settings.book.keywords"}</b><span>{$keywords|default:"—"|escape}</span></div>
					<div><b>{translate key="plugins.generic.ompCollectionManager.volumePage.concept"}</b><span>{$concept|strip_tags|truncate:400|default:"—"|escape}</span></div>
				</div>
				<a class="ocm-btn" href="{$bookWorkflowUrl|escape}">{translate key="plugins.generic.ompCollectionManager.settings.book.edit"}</a>

			{elseif $section == 'timeline'}
				<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.timeline"}</h2>
				<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.timeline.intro"}</p>
				<form method="post" action="{url page="ompCollectionManager" op="saveVolumeSettings"}">
					{csrf}
					<input type="hidden" name="bookId" value="{$bookId|escape}">
					<input type="hidden" name="section" value="timeline">
					{* First submit button: the one Enter in a text field triggers. *}
					<button type="submit" class="ocm-default" name="action" value="save" tabindex="-1" aria-hidden="true">{translate key="common.save"}</button>
					<table class="ocm-ms">
						<tr>
							<th>{translate key="plugins.generic.ompCollectionManager.settings.timeline.date"}</th>
							<th>{translate key="plugins.generic.ompCollectionManager.settings.timeline.label"}</th>
							<th class="c">{translate key="plugins.generic.ompCollectionManager.settings.timeline.chapterDeadline"}</th>
							<th></th>
						</tr>
						{foreach from=$milestones item=milestone key=i name=ms}
							<tr>
								<td><input type="hidden" name="milestones[{$i}][id]" value="{$milestone.id|escape}"><input class="ocm-in" style="width:150px" name="milestones[{$i}][date]" maxlength="64" value="{$milestone.date|escape}" placeholder="YYYY-MM-DD" aria-label="{translate key="plugins.generic.ompCollectionManager.settings.timeline.date"}"></td>
								<td><input class="ocm-in" name="milestones[{$i}][label]" maxlength="255" value="{$milestone.label|escape}" aria-label="{translate key="plugins.generic.ompCollectionManager.settings.timeline.label"}"></td>
								<td class="c"><input type="radio" name="chapterDeadline" value="{$i}"{if $milestone.isChapterDeadline} checked{/if} aria-label="{translate key="plugins.generic.ompCollectionManager.settings.timeline.chapterDeadline"}"></td>
								<td class="c">
									<button type="submit" class="ocm-icon" name="action" value="up-{$i}"{if $smarty.foreach.ms.first} disabled{/if} title="{translate key="plugins.generic.ompCollectionManager.settings.up"}">↑</button>
									<button type="submit" class="ocm-icon" name="action" value="down-{$i}"{if $smarty.foreach.ms.last} disabled{/if} title="{translate key="plugins.generic.ompCollectionManager.settings.down"}">↓</button>
									<button type="submit" class="ocm-icon" name="action" value="remove-{$i}" title="{translate key="plugins.generic.ompCollectionManager.settings.remove"}">✕</button>
								</td>
							</tr>
						{/foreach}
						<tr><td colspan="2"></td><td class="c"><label class="ocm-note"><input type="radio" name="chapterDeadline" value=""{if !$milestones|@count} checked{/if}> {translate key="plugins.generic.ompCollectionManager.settings.timeline.none"}</label></td><td></td></tr>
					</table>
					<p><button type="submit" class="ocm-btn" name="action" value="add">+ {translate key="plugins.generic.ompCollectionManager.settings.timeline.add"}</button></p>
					<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.timeline.dateHelp"}</p>
					<div class="ocm-chk"><label><input type="checkbox" name="moveChapters" value="1"{if $moveChapters} checked{/if}> {translate key="plugins.generic.ompCollectionManager.settings.timeline.moveChapters" follow=$deadlineCounts.follow own=$deadlineCounts.own}</label></div>
					<div class="ocm-foot"><button type="submit" class="ocm-btn pri" name="action" value="save">{translate key="common.save"}</button></div>
				</form>

			{elseif $section == 'guidelines'}
				<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.guidelines"}</h2>
				<form method="post" action="{url page="ompCollectionManager" op="saveVolumeSettings"}" enctype="multipart/form-data">
					{csrf}
					<input type="hidden" name="bookId" value="{$bookId|escape}">
					<input type="hidden" name="section" value="guidelines">
					{* First submit button: the one Enter in a text field triggers. *}
					<button type="submit" class="ocm-default" name="action" value="save" tabindex="-1" aria-hidden="true">{translate key="common.save"}</button>
					<div class="ocm-two">
						{foreach from=["guidelines.length","guidelines.language"] item=name}
							<div class="ocm-field"><label for="f-{$name|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.$name"}</label><input class="ocm-in" id="f-{$name|escape}" name="settings[{$name}]" value="{$settings[$name]|escape}"></div>
						{/foreach}
					</div>
					<div class="ocm-field">
						<label for="f-citation">{translate key="plugins.generic.ompCollectionManager.volumePage.guidelines.citationStyle"}</label>
						<div class="ocm-style-pick">
							<select class="ocm-in" id="f-citation" name="settings[guidelines.citationStyle]">
								<option value="">—</option>
								{foreach from=$citationStyles key=styleKey item=styleLabel}<option value="{$styleKey|escape}"{if $settings['guidelines.citationStyle'] == $styleKey} selected{/if}>{$styleLabel|escape}</option>{/foreach}
								{if $customCitationStyles}
									<optgroup label="{translate key="plugins.generic.ompCollectionManager.settings.guidelines.uploadedStyles"}">
										{foreach from=$customCitationStyles key=styleKey item=styleLabel}<option value="{$styleKey|escape}"{if $settings['guidelines.citationStyle'] == $styleKey} selected{/if}>{$styleLabel|escape}</option>{/foreach}
									</optgroup>
								{/if}
								<option value="other"{if $settings['guidelines.citationStyle'] == 'other'} selected{/if}>{translate key="plugins.generic.ompCollectionManager.settings.guidelines.otherStyle"}</option>
							</select>
							<details class="ocm-style-add"{if $styleOpen} open{/if}>
								<summary class="ocm-btn" title="{translate key="plugins.generic.ompCollectionManager.settings.guidelines.addStyle"}" aria-label="{translate key="plugins.generic.ompCollectionManager.settings.guidelines.addStyle"}">+</summary>
								<div class="ocm-style-upload">
									<label for="f-csl">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.addStyle"}</label>
									<input type="file" id="f-csl" name="cslFile">
									<button type="submit" class="ocm-btn" name="action" value="addStyle">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.uploadStyle"}</button>
									<div class="help">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.addStyleHelp"}</div>
								</div>
							</details>
						</div>
						<div class="help">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.citationHelp"}</div>
					</div>
					<div class="ocm-field"><label for="f-notes">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.citationNotes"}</label><textarea class="ocm-in" id="f-notes" rows="2" name="settings[guidelines.citationNotes]">{$settings['guidelines.citationNotes']|escape}</textarea></div>
					<div class="ocm-two">
						{foreach from=["guidelines.abstract","guidelines.fileFormat","guidelines.figures","guidelines.licence"] item=name}
							<div class="ocm-field"><label for="f-{$name|escape}">{translate key="plugins.generic.ompCollectionManager.volumePage.$name"}</label><input class="ocm-in" id="f-{$name|escape}" name="settings[{$name}]" value="{$settings[$name]|escape}"></div>
						{/foreach}
					</div>
					<div class="ocm-field"><label for="f-review">{translate key="plugins.generic.ompCollectionManager.volumePage.guidelines.review"}</label><input class="ocm-in" id="f-review" name="settings[guidelines.review]" value="{$settings['guidelines.review']|escape}"></div>
					<div class="ocm-field"><label for="f-house">{translate key="plugins.generic.ompCollectionManager.volumePage.houseStyle"}</label><textarea class="ocm-in" id="f-house" rows="5" name="settings[guidelines.houseStyle]">{$settings['guidelines.houseStyle']|escape}</textarea></div>
					<div class="ocm-field"><label for="f-contact">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.contact"}</label><input class="ocm-in" id="f-contact" name="settings[contact]" value="{$settings.contact|escape}"><div class="help">{translate key="plugins.generic.ompCollectionManager.settings.guidelines.contactHelp"}</div></div>
					<div class="ocm-foot"><button type="submit" class="ocm-btn pri" name="action" value="save">{translate key="common.save"}</button></div>
				</form>

			{elseif $section == 'correspondence'}
				<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.correspondence"}</h2>
				<form method="post" action="{url page="ompCollectionManager" op="saveVolumeSettings"}">
					{csrf}
					<input type="hidden" name="bookId" value="{$bookId|escape}">
					<input type="hidden" name="section" value="correspondence">
					<p>{translate key="plugins.generic.ompCollectionManager.settings.correspondence.explanation"}</p>
					{foreach from=$correspondents item=person}
						<div class="ocm-chk"><label><input type="checkbox" name="correspondents[]" value="{$person.email|escape}"{if $person.selected} checked{/if}> {$person.name|escape} &lt;{$person.email|escape}&gt;{if !$person.userId} · <span class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.correspondence.noAccount"}</span>{/if}</label></div>
					{/foreach}
					{if $correspondentsNone}<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.correspondence.none"}</p>{/if}
					<div class="ocm-foot"><button type="submit" class="ocm-btn pri">{translate key="common.save"}</button></div>
				</form>

			{elseif $section == 'visibility'}
				<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.visibility"}</h2>
				<form method="post" action="{url page="ompCollectionManager" op="saveVolumeSettings"}">
					{csrf}
					<input type="hidden" name="bookId" value="{$bookId|escape}">
					<input type="hidden" name="section" value="visibility">
					{foreach from=["visibility.progress","visibility.toc","visibility.tocAuthors"] item=name}
						<div class="ocm-chk"><label><input type="checkbox" name="settings[{$name}]" value="1"{if $settings[$name] == '1'} checked{/if}> {translate key="plugins.generic.ompCollectionManager.settings.$name"}</label></div>
					{/foreach}
					<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.visibility.invited"}</p>
					<div class="ocm-foot"><button type="submit" class="ocm-btn pri">{translate key="common.save"}</button></div>
				</form>

			{elseif $section == 'files'}
				{include file=$volumeFilesSection}

			{elseif $section == 'announcement'}
				{include file=$volumeAnnouncementSection}
			{/if}
		</div>
	</div>
</div>
{/block}
