{include file="frontend/components/header.tpl" pageTitle="plugins.generic.ompCollectionManager.name"}

<div class="page page_chapter_message">
	<p>{$message|escape}</p>
	{if $loginUrl}
		<p><a href="{$loginUrl|escape}">{translate key="user.login"}</a></p>
	{/if}
</div>

{include file="frontend/components/footer.tpl"}
