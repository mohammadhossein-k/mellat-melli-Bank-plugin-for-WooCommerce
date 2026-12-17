(function () {
	const form = document.getElementById('redirect_to_mellat');
	if (form && form.hasAttribute('data-mellat-autosubmit')) {
		form.submit();
	}
})();
