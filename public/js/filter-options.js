document.addEventListener('change', function (event) {
   const source = event.target;
   if (!(source instanceof HTMLSelectElement) || !source.matches('[data-generic-mapping]')) {
      return;
   }
   const selected = source.selectedOptions[0];
   const fieldset = source.closest('fieldset');
   if (!selected || !fieldset) {
      return;
   }
   fieldset.querySelectorAll('select[data-generic-mapping]').forEach(function (mapping) {
      Array.from(mapping.options).forEach(function (option) {
         if (!option.dataset.originalLabel) {
            option.dataset.originalLabel = option.textContent;
         }
         const suggested = mapping !== source && selected.dataset.domain
            && selected.dataset.domain === option.dataset.domain
            && selected.dataset.linkfield === option.dataset.linkfield
            && selected.dataset.searchField === option.dataset.searchField;
         option.textContent = option.dataset.originalLabel + (suggested ? ' (' + mapping.dataset.suggestedLabel + ')' : '');
      });
   });
});