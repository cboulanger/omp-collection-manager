{**
 * templates/editorMessage.tpl
 *
 * A short message on the editors' pages, inside the editorial backend.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="page ocm">
	<p>{$message|escape}</p>
</div>
{/block}
