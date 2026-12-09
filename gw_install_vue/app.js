(() => {
  const { createApp } = Vue;

  createApp({
    data() {
      return {
        currentStep: 0,
        language: 'ru',
        showRequirements: true,
        demoRunning: false,
        demoPhase: '',
        taskProgress: 0,
        progressMessage: 'Ожидание запуска',
        form: {
          acceptLicense: false,
          dbType: 'MySQLi',
          dbHost: '',
          dbUser: '',
          dbPassword: '',
          dbPrefix: '',
          databaseMode: 'new',
          newDatabase: '',
          existingDatabase: '',
          loadSampleData: true,
          adminName: '',
          adminEmail: '',
          adminLogin: '',
          adminPassword: '',
          protocol: 'https://',
          serverHost: '',
          serverPath: ''
        },
        steps: [
          { id: 1, title: 'Лицензия', subtitle: 'Условия использования' },
          { id: 2, title: 'База данных', subtitle: 'Параметры подключения' },
          { id: 3, title: 'Проверка системы', subtitle: 'Окружение и права' },
          { id: 4, title: 'Администратор', subtitle: 'Учётная запись и адрес' },
          { id: 5, title: 'Установка', subtitle: 'Структура и настройки' },
          { id: 6, title: 'Начальные данные', subtitle: 'Темы, словари, индексы' },
          { id: 7, title: 'Завершение', subtitle: 'Итоговая информация' }
        ],
        requirements: [
          { name: 'Версия PHP', required: '8.5.x', description: 'Версия PHP на сервере', ok: true },
          { name: 'Расширение MySQLi', required: 'Включено', description: 'Доступ к серверу MySQL', ok: true },
          { name: 'Расширение XMLReader', required: 'Включено', description: 'Чтение XML-файлов установки', ok: true },
          { name: 'Расширение mbstring', required: 'Включено', description: 'Работа с многобайтовыми строками', ok: true },
          { name: 'Права на временные каталоги', required: 'Запись', description: 'Каталоги данных приложения', ok: true },
          { name: 'Файл db_config.php', required: 'Запись', description: 'Конфигурация базы данных', ok: false }
        ],
        actions: (window.GLOSSWORD_INSTALL_ACTIONS || []).map((action) => ({
          ...action,
          status: 'pending'
        }))
      };
    },
    computed: {
      progressPercent() {
        return this.currentStep === 0
          ? 0
          : Math.round((this.currentStep / this.steps.length) * 100);
      },
      pageTitle() {
        if (this.currentStep === 0) return 'Добро пожаловать в Glossword';

        return [
          '',
          'Лицензионное соглашение',
          'Параметры базы данных',
          'Проверка системных требований',
          'Учётная запись и адрес установки',
          'Установка Glossword',
          'Загрузка начальных данных',
          'Установка завершена'
        ][this.currentStep];
      },
      pageDescription() {
        if (this.currentStep === 0) return 'Выберите язык интерфейса и ознакомьтесь с этапами установки.';

        return [
          '',
          'Ознакомьтесь с условиями лицензии Glossword.',
          'Укажите данные подключения и выберите, какую базу данных использовать.',
          'Просмотрите параметры, которые установщик обычно проверяет перед началом.',
          'Заполните данные администратора и адрес, по которому будет доступен сайт.',
          'Здесь будут выполняться основные действия установки.',
          'Выберите и загрузите дополнительные данные приложения.',
          'Проверьте итоговую информацию об установке.'
        ][this.currentStep];
      },
      fullUrl() {
        const host = this.form.serverHost.trim();
        if (!host) return '';

        const path = this.form.serverPath.trim().replace(/^\/+|\/+$/g, '');
        return `${this.form.protocol}${host}${path ? `/${path}` : ''}`;
      },
      visibleActions() {
        const phase = this.currentStep === 5 ? 'install' : 'content';
        return this.actions.filter((action) => action.phase === phase);
      }
    },
    methods: {
      goToStep(step) {
        this.currentStep = Math.min(Math.max(step, 0), this.steps.length);
      },
      nextStep() {
        this.goToStep(this.currentStep + 1);
      },
      previousStep() {
        this.goToStep(this.currentStep - 1);
      },
      restart() {
        this.currentStep = 0;
        this.demoRunning = false;
        this.demoPhase = '';
        this.taskProgress = 0;
        this.progressMessage = 'Ожидание запуска';
        this.actions.forEach((action) => {
          action.status = 'pending';
        });
      },
      stepStatusClass(step) {
        if (step < this.currentStep) return 'bg-emerald-600 text-white';
        if (step === this.currentStep) return 'bg-sky-800 text-white';
        return 'bg-white text-slate-500 ring-1 ring-slate-200';
      },
      actionStatusClass(status) {
        if (status === 'done') return 'bg-emerald-100 text-emerald-800';
        if (status === 'running') return 'animate-pulse bg-sky-100 text-sky-800';
        return 'bg-slate-100 text-slate-500';
      },
      actionStatusLabel(status) {
        if (status === 'done') return 'Готово';
        if (status === 'running') return 'Выполняется';
        return 'Ожидает';
      },
      runDemo(phase) {
        if (this.demoRunning) return;

        const phaseActions = this.actions.filter((action) => action.phase === phase);
        if (!phaseActions.length) return;

        this.demoRunning = true;
        this.demoPhase = phase;
        this.taskProgress = 0;
        this.progressMessage = 'Подготовка демонстрации';
        phaseActions.forEach((action) => {
          action.status = 'pending';
        });

        let actionIndex = 0;
        const timer = window.setInterval(() => {
          if (actionIndex >= phaseActions.length) {
            window.clearInterval(timer);
            this.demoRunning = false;
            this.taskProgress = 100;
            this.progressMessage = 'Демонстрация завершена';
            return;
          }

          const action = phaseActions[actionIndex];
          action.status = 'running';
          this.progressMessage = action.title;

          window.setTimeout(() => {
            action.status = 'done';
            actionIndex += 1;
            this.taskProgress = Math.round((actionIndex / phaseActions.length) * 100);
          }, 350);
        }, 700);
      }
    }
  }).mount('#app');
})();
