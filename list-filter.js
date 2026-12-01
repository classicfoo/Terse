document.querySelectorAll('[data-list-filter]').forEach((filter) => {
    const input = filter.querySelector('[data-list-filter-input]');
    const groups = filter.querySelectorAll('[data-list-filter-group]');
    const emptyMessage = filter.querySelector('[data-list-filter-empty]');

    if (!input || !emptyMessage) {
        return;
    }

    const applyFilter = () => {
        const terms = input.value
            .trim()
            .toLocaleLowerCase()
            .split(/\s+/)
            .filter(Boolean);
        let visibleItemCount = 0;

        groups.forEach((group) => {
            let visibleGroupItemCount = 0;

            group.querySelectorAll('[data-list-filter-item]').forEach((item) => {
                const title = (item.dataset.listFilterText || '').toLocaleLowerCase();
                const matches = terms.length === 0 || terms.some((term) => title.includes(term));

                item.hidden = !matches;
                if (matches) {
                    visibleGroupItemCount += 1;
                }
            });

            group.hidden = visibleGroupItemCount === 0;
            visibleItemCount += visibleGroupItemCount;
        });

        emptyMessage.hidden = visibleItemCount !== 0;
    };

    input.addEventListener('input', applyFilter);
    applyFilter();
});
