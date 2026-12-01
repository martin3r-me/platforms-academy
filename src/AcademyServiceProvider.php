<?php

namespace Platform\Academy;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Platform\Core\PlatformCore;
use Platform\Core\Routing\ModuleRouter;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class AcademyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/academy.php', 'academy');
    }

    public function boot(): void
    {
        if (
            config()->has('academy.routing') &&
            config()->has('academy.navigation') &&
            PlatformCore::modulesTableExists()
        ) {
            PlatformCore::registerModule([
                'key'        => 'academy',
                'maturity'   => 'beta',
                'title'      => 'Academy',
                'group'      => 'content',
                'routing'    => config('academy.routing'),
                'guard'      => config('academy.guard'),
                'navigation' => config('academy.navigation'),
                'sidebar'    => config('academy.sidebar'),
            ]);
        }

        if (PlatformCore::getModule('academy')) {
            ModuleRouter::group('academy', function () {
                $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            });

            // API-Routen (Prefix /api/academy, Bearer-Token via 'api.auth').
            ModuleRouter::apiGroup('academy', function () {
                $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
            });
        }

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->publishes([
            __DIR__.'/../config/academy.php' => config_path('academy.php'),
        ], 'config');

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'academy');

        $this->registerLivewireComponents();

        $this->registerTools();

        // Pflichtkurse in die persönliche Sicht (home) einspeisen — über den
        // PersonActivityRegistry-Kontrakt der organization (falls vorhanden).
        try {
            $registryClass = \Platform\Organization\Services\PersonActivityRegistry::class;
            if (class_exists($registryClass)) {
                resolve($registryClass)->register(
                    new \Platform\Academy\Organization\AcademyPersonActivityProvider()
                );
            }
        } catch (\Throwable $e) {
            // organization nicht verfügbar — Pflichtkurse erscheinen dann nur auf der eigenen Seite.
        }

        // Pflichtkurs-Wartung: Command + täglicher Scheduler.
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Platform\Academy\Console\Commands\RunAssignmentMaintenanceCommand::class,
            ]);
        }

        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('academy:assignments-tick')->dailyAt('08:00')->withoutOverlapping();
        });
    }

    protected function registerTools(): void
    {
        try {
            $registry = resolve(\Platform\Core\Tools\ToolRegistry::class);

            // Overview
            $registry->register(new \Platform\Academy\Tools\AcademyOverviewTool());

            // Categories ("Schools")
            $registry->register(new \Platform\Academy\Tools\ListAcademyCategoriesTool());
            $registry->register(new \Platform\Academy\Tools\CreateAcademyCategoryTool());
            $registry->register(new \Platform\Academy\Tools\UpdateAcademyCategoryTool());
            $registry->register(new \Platform\Academy\Tools\DeleteAcademyCategoryTool());
            $registry->register(new \Platform\Academy\Tools\SeedAcademyCategoriesTool());

            // Enrollments ("Meine Academy")
            $registry->register(new \Platform\Academy\Tools\ListMyEnrollmentsTool());
            $registry->register(new \Platform\Academy\Tools\EnrollInPathTool());
            $registry->register(new \Platform\Academy\Tools\DropEnrollmentTool());

            // Topics
            $registry->register(new \Platform\Academy\Tools\ListAcademyTopicsTool());
            $registry->register(new \Platform\Academy\Tools\GetAcademyTopicTool());
            $registry->register(new \Platform\Academy\Tools\CreateAcademyTopicTool());
            $registry->register(new \Platform\Academy\Tools\UpdateAcademyTopicTool());
            $registry->register(new \Platform\Academy\Tools\DeleteAcademyTopicTool());

            // Lessons (incl. content-ops on update)
            $registry->register(new \Platform\Academy\Tools\ListAcademyLessonsTool());
            $registry->register(new \Platform\Academy\Tools\GetAcademyLessonTool());
            $registry->register(new \Platform\Academy\Tools\CreateAcademyLessonTool());
            $registry->register(new \Platform\Academy\Tools\UpdateAcademyLessonTool());
            $registry->register(new \Platform\Academy\Tools\DeleteAcademyLessonTool());

            // Quizzes ("Concept-Checks") — gaten den Lektions-Abschluss
            $registry->register(new \Platform\Academy\Tools\GetAcademyQuizTool());
            $registry->register(new \Platform\Academy\Tools\UpsertAcademyQuizTool());
            $registry->register(new \Platform\Academy\Tools\DeleteAcademyQuizTool());

            // Paths + pivot
            $registry->register(new \Platform\Academy\Tools\ListAcademyPathsTool());
            $registry->register(new \Platform\Academy\Tools\GetAcademyPathTool());
            $registry->register(new \Platform\Academy\Tools\CreateAcademyPathTool());
            $registry->register(new \Platform\Academy\Tools\UpdateAcademyPathTool());
            $registry->register(new \Platform\Academy\Tools\DeleteAcademyPathTool());
            $registry->register(new \Platform\Academy\Tools\AttachLessonToPathTool());
            $registry->register(new \Platform\Academy\Tools\DetachLessonFromPathTool());
            $registry->register(new \Platform\Academy\Tools\ReorderPathLessonsTool());

            // Kurs-Zuweisungen / Pflichtkurse
            $registry->register(new \Platform\Academy\Tools\CreateCourseAssignmentTool());
            $registry->register(new \Platform\Academy\Tools\ListCourseAssignmentsTool());
            $registry->register(new \Platform\Academy\Tools\GetCourseAssignmentTool());
            $registry->register(new \Platform\Academy\Tools\UpdateCourseAssignmentTool());
            $registry->register(new \Platform\Academy\Tools\DeleteCourseAssignmentTool());
            $registry->register(new \Platform\Academy\Tools\ResyncCourseAssignmentTool());
        } catch (\Throwable $e) {
            // ToolRegistry not available yet (e.g. during migrations)
        }
    }

    protected function registerLivewireComponents(): void
    {
        $basePath = __DIR__ . '/Livewire';
        $baseNamespace = 'Platform\\Academy\\Livewire';
        $prefix = 'academy';

        if (!is_dir($basePath)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace($basePath . DIRECTORY_SEPARATOR, '', $file->getPathname());
            $classPath = str_replace(['/', '.php'], ['\\', ''], $relativePath);
            $class = $baseNamespace . '\\' . $classPath;

            if (!class_exists($class)) {
                continue;
            }

            $aliasPath = str_replace(['\\', '/'], '.', Str::kebab(str_replace('.php', '', $relativePath)));
            $alias = $prefix . '.' . $aliasPath;

            Livewire::component($alias, $class);
        }
    }
}
