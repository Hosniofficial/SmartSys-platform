export const shouldWarnAboutMissingCogs = ({ netSales, cogsTotal }) =>
  Number(netSales) > 0 && Number(cogsTotal) === 0
