{**
 * templates/volumePreview.tpl
 *
 * "Volume page" tab: the volume page as chapter authors see it.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="page ocm">
	<p class="ocm-note"><a href="{$proposalsUrl|escape}">{translate key="plugins.generic.ompCollectionManager.proposals.title"}</a> · {$phaseLabel|escape}</p>
	<h1>{$bookTitle|escape}</h1>
	{include file=$volumeTabs}
	<div class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.volumeTabs.previewNote"}</div>
	<div class="ocm-panel">
		{include file=$volumeContent}
	</div>
</div>
{/block}
