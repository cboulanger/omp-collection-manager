{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="page ocm">

<h1>{translate key="plugins.generic.ompCollectionManager.proposals.sentTitle"}</h1>
<p>{translate key="plugins.generic.ompCollectionManager.proposals.sentIntro" sentCount=$sentCount}</p>

{if $suppressed}
	<p class="ocm-notice">{translate key="plugins.generic.ompCollectionManager.proposals.suppressed"}</p>
{/if}

<p><a href="{url page="ompCollectionManager" op="proposals"}">{translate key="plugins.generic.ompCollectionManager.proposals.back"}</a></p>

</div>
{/block}
