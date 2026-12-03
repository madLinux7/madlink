const configuredBase = document.querySelector<HTMLMetaElement>(
  'meta[name="madlink-dashboard-base"]',
)?.content

export const dashboardBase = configuredBase?.startsWith('/') ? configuredBase : '/dashboard/'
