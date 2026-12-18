if (import.meta.env.DEV) {
  const [{ createApp }, { default: Gallery }] = await Promise.all([
    import('vue'),
    import('./StaffUiGallery.vue'),
    import('../../css/app.css'),
    import('../../css/staff-theme.css'),
    import('../../css/staff-shell.css'),
    import('../../css/staff-components.css'),
  ])
  createApp(Gallery).mount('#app')
}
