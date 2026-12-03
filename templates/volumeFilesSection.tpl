{* Settings section "Downloads": files offered on the volume page. Included by volumeSettings.tpl. *}
<h2>{translate key="plugins.generic.ompCollectionManager.settings.section.files"}</h2>
<p class="ocm-note">{translate key="plugins.generic.ompCollectionManager.settings.files.intro"}</p>
<form method="post" enctype="multipart/form-data" action="{url page="ompCollectionManager" op="saveVolumeSettings"}">
	{csrf}
	<input type="hidden" name="bookId" value="{$bookId|escape}">
	<input type="hidden" name="section" value="files">
	{* First submit button: the one Enter in a text field triggers. *}
	<button type="submit" class="ocm-default" name="action" value="default" tabindex="-1" aria-hidden="true">{translate key="common.save"}</button>
	{if $fileRows}
		<table class="ocm-ms">
			<tr>
				<th>{translate key="plugins.generic.ompCollectionManager.settings.files.label"}</th>
				<th>{translate key="plugins.generic.ompCollectionManager.settings.files.file"}</th>
				<th>{translate key="plugins.generic.ompCollectionManager.settings.files.replace"}</th>
				<th></th>
			</tr>
			{foreach from=$fileRows item=file name=files}
				<tr>
					<td><input class="ocm-in" name="labels[{$file.id}]" maxlength="255" value="{$file.label|escape}" aria-label="{translate key="plugins.generic.ompCollectionManager.settings.files.label"}"></td>
					<td><a href="{$file.url|escape}">{$file.name|escape}</a><br><span class="ocm-note">{$file.date|escape}</span></td>
					<td><input type="file" name="replace{$file.id}" accept="{$fileExtensions|escape}" aria-label="{translate key="plugins.generic.ompCollectionManager.settings.files.replace"}"> <button type="submit" class="ocm-icon" name="action" value="replace-{$file.id}">{translate key="plugins.generic.ompCollectionManager.settings.files.replace"}</button></td>
					<td class="c">
						<button type="submit" class="ocm-icon" name="action" value="up-{$file.id}"{if $smarty.foreach.files.first} disabled{/if} title="{translate key="plugins.generic.ompCollectionManager.settings.up"}">↑</button>
						<button type="submit" class="ocm-icon" name="action" value="down-{$file.id}"{if $smarty.foreach.files.last} disabled{/if} title="{translate key="plugins.generic.ompCollectionManager.settings.down"}">↓</button>
						<button type="submit" class="ocm-icon" name="action" value="delete-{$file.id}" title="{translate key="plugins.generic.ompCollectionManager.settings.remove"}">✕</button>
					</td>
				</tr>
			{/foreach}
		</table>
		<div class="ocm-foot"><button type="submit" class="ocm-btn" name="action" value="labels">{translate key="plugins.generic.ompCollectionManager.settings.files.saveLabels"}</button></div>
	{/if}

	<h3>{translate key="plugins.generic.ompCollectionManager.settings.files.add"}</h3>
	<div class="ocm-two">
		<div class="ocm-field"><label for="f-label">{translate key="plugins.generic.ompCollectionManager.settings.files.label"}</label><input class="ocm-in" id="f-label" name="label" maxlength="255" placeholder="{translate key="plugins.generic.ompCollectionManager.settings.files.labelExample"}"></div>
		<div class="ocm-field"><label for="f-file">{translate key="plugins.generic.ompCollectionManager.settings.files.file"}</label><input type="file" id="f-file" name="volumeFile" accept="{$fileExtensions|escape}"></div>
	</div>
	<div class="ocm-foot"><button type="submit" class="ocm-btn pri" name="action" value="upload">{translate key="plugins.generic.ompCollectionManager.settings.files.upload"}</button></div>
</form>
