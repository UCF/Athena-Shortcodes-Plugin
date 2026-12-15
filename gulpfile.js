const fs = require('fs');
const browserSync = require('browser-sync').create();
const gulp = require('gulp');
const autoprefixer = require('gulp-autoprefixer');
const cleanCSS = require('gulp-clean-css');
const rename = require('gulp-rename');
const sass = require('gulp-sass')(require('sass'));
const readme = require('gulp-readme-to-markdown');
const merge = require('merge');


let config = {
  src: {
    scssPath: './src/scss',
  },
  dist: {
    cssPath: './static/css',
    fontPath: './static/fonts'
  },
  packagesPath: './node_modules',
  sync: false,
  syncTarget: 'http://localhost/wordpress/'
};

/* eslint-disable no-sync */
if (fs.existsSync('./gulp-config.json')) {
  const overrides = JSON.parse(fs.readFileSync('./gulp-config.json'));
  config = merge(config, overrides);
}
/* eslint-enable no-sync */


//
// Helper functions
//

// Base SCSS linting function
// NOTE: see linter rules and excluded files in .stylelintrc.json
async function lintSCSS(src) {
  const stylelint = (await import('stylelint')).default;
  const result = await stylelint.lint({
    files: src,
    formatter: 'string'
  });

  if (result.report) {
    console.log(result.report); // eslint-disable-line no-console
  }

  if (result.errored) {
    throw new Error('Stylelint found errors in SCSS files.');
  }
}

// Base SCSS compile function
function buildCSS(src, dest) {
  dest = dest || config.dist.cssPath;

  return gulp.src(src)
    .pipe(sass({
      loadPaths: [config.src.scssPath, config.packagesPath],
      // quietDeps hides warnings from Athena and Bootstrap. Our own files
      // still warn, except for `@import`: silenceDeprecations applies to
      // every file, and our entry files must `@import` Athena until it
      // supports `@use` (Bootstrap 6).
      quietDeps: true,
      silenceDeprecations: ['import']
    })
      .on('error', function (error) {
        sass.logError.call(this, error);
        process.exitCode = 1;
      }))
    .pipe(cleanCSS())
    .pipe(autoprefixer({
      // Supported browsers added in package.json ("browserslist")
      cascade: false
    }))
    .pipe(rename({
      extname: '.min.css'
    }))
    .pipe(gulp.dest(dest));
}

// BrowserSync reload function
function serverReload(done) {
  if (config.sync) {
    browserSync.reload();
  }
  done();
}

// BrowserSync serve function
function serverServe(done) {
  if (config.sync) {
    browserSync.init({
      proxy: {
        target: config.syncTarget
      }
    });
  }
  done();
}


//
// Installation of components/dependencies
//

// Copy Athena v1 fonts
gulp.task('move-components-athena-v1-fonts', () => {
  return gulp.src(`${config.packagesPath}/ucf-athena-framework-v1/dist/fonts/**/*`)
    .pipe(gulp.dest(config.dist.fontPath));
});

// Copy Athena v2 fonts. Their directory names don't overlap with v1's,
// so both sets share static/fonts.
gulp.task('move-components-athena-v2-fonts', () => {
  return gulp.src(`${config.packagesPath}/ucf-athena-framework/dist/fonts/**/*`)
    .pipe(gulp.dest(config.dist.fontPath));
});

// Run all component-related tasks
gulp.task('components', gulp.parallel(
  'move-components-athena-v1-fonts',
  'move-components-athena-v2-fonts'
));


//
// CSS
//

// Lint all plugin scss files
gulp.task('scss-lint-plugin', () => {
  return lintSCSS(`${config.src.scssPath}/*.scss`);
});

// Build WYSIWYG editor stylesheet for Athena v1 sites
gulp.task('scss-build-editor-v1', () => {
  return buildCSS(`${config.src.scssPath}/athena-editor-styles.scss`);
});

// Build WYSIWYG editor stylesheet for Athena v2 sites
gulp.task('scss-build-editor-v2', () => {
  return buildCSS(`${config.src.scssPath}/athena-editor-styles-v2.scss`);
});

// All plugin css-related tasks
gulp.task('css', gulp.series(
  'scss-lint-plugin',
  gulp.parallel('scss-build-editor-v1', 'scss-build-editor-v2')
));


//
// Documentation
//

// Generates a README.md from README.txt
gulp.task('readme', () => {
  return gulp.src('readme.txt')
    .pipe(readme({
      details: false,
      screenshot_ext: [] // eslint-disable-line camelcase
    }))
    .pipe(gulp.dest('.'));
});


//
// Rerun tasks when files change
//
gulp.task('watch', (done) => {
  serverServe(done);

  gulp.watch(`${config.src.scssPath}/**/*.scss`, gulp.series('css', serverReload));
  gulp.watch('./**/*.php', gulp.series(serverReload));
});


//
// Default task
//
gulp.task('default', gulp.series('components', 'css', 'readme'));
