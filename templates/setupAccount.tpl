{include file="frontend/components/header.tpl" pageTitleTranslated=$chapterTitle}

<div class="page page_chapter_setup">
	<h1>{$chapterTitle|escape}</h1>
	<p>{translate key="plugins.generic.ompCollectionManager.chapter.setup.intro"}</p>

	{if $error}
		<div class="cmp_notification cmp_notification_error">{$error|escape}</div>
	{/if}

	<form method="post" action="{url page="ompCollectionManager" op="chapter" path=$chapterKey}">
		{csrf}
		<div class="cmp_form">
			<div class="fields">
				<div class="field">
					<label for="givenName">{translate key="user.givenName"}</label>
					<input type="text" name="givenName" id="givenName" value="" required>
				</div>
				<div class="field">
					<label for="familyName">{translate key="user.familyName"}</label>
					<input type="text" name="familyName" id="familyName" value="" required>
				</div>
				<div class="field">
					<label for="username">{translate key="user.username"}</label>
					<input type="text" name="username" id="username" value="" required>
				</div>
				<div class="field">
					<label for="password">{translate key="user.password"}</label>
					<input type="password" name="password" id="password" value="" required>
				</div>
			</div>
			<div class="buttons">
				<button type="submit" class="submit">{translate key="plugins.generic.ompCollectionManager.chapter.setup.submit"}</button>
			</div>
		</div>
	</form>
</div>

{include file="frontend/components/footer.tpl"}
