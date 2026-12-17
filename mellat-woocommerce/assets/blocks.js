(function () {
	const { createElement } = window.wp.element;
	const { decodeEntities } = window.wp.htmlEntities;

	for (const [name, fallback] of [['bankmellat', 'بانک ملت'], ['pl_wc_sadad', 'بانک ملی ایران (سداد)']]) {
		const settings = window.wc.wcSettings.getSetting(name + '_data', null);
		if (!settings || !settings.supports) {
			continue;
		}
		const title = decodeEntities(settings.title || fallback);
		const description = decodeEntities(settings.description || '');
		window.wc.wcBlocksRegistry.registerPaymentMethod({
			name,
			label: createElement('span', null, title),
			ariaLabel: title,
			content: createElement('div', null, description),
			edit: createElement('div', null, description),
			canMakePayment: () => true,
			supports: { features: settings.supports },
		});
	}
})();
