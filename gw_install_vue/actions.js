window.GLOSSWORD_INSTALL_ACTIONS = [
  {
    id: 'database-schema',
    phase: 'install',
    title: 'Создание структуры базы данных',
    description: 'Подготовка таблиц и индексов Glossword.'
  },
  {
    id: 'base-records',
    phase: 'install',
    title: 'Добавление базовых настроек',
    description: 'Запись начальных параметров приложения.'
  },
  {
    id: 'admin-account',
    phase: 'install',
    title: 'Создание учётной записи администратора',
    description: 'Подготовка начального пользователя.'
  },
  {
    id: 'config-file',
    phase: 'install',
    title: 'Создание файла конфигурации',
    description: 'Запись параметров подключения и адреса сайта.'
  },
  {
    id: 'custom-pages',
    phase: 'install',
    title: 'Добавление системных страниц',
    description: 'Импорт стандартных пользовательских страниц.'
  },
  {
    id: 'sample-dictionary',
    phase: 'content',
    title: 'Демонстрационный словарь',
    description: 'Необязательный пример словаря и терминов.'
  },
  {
    id: 'topics',
    phase: 'content',
    title: 'Начальные темы',
    description: 'Импорт стартовой карты тем.'
  },
  {
    id: 'visual-themes',
    phase: 'content',
    title: 'Визуальные темы',
    description: 'Добавление доступных тем оформления.'
  },
  {
    id: 'alphabetic-indexes',
    phase: 'content',
    title: 'Алфавитные индексы',
    description: 'Загрузка профилей алфавитного порядка.'
  }
];
