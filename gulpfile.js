var gulp = require('gulp');
var less = require('gulp-less');
var LessPluginCleanCSS = require('less-plugin-clean-css');
var jshint = require('gulp-jshint');
var stylish = require('jshint-stylish');
var phpcs = require('gulp-phpcs');
var spawn = require('child_process').spawn;

phpCS = function (cb) {
    return gulp.src(['src/**/*.php', 'config/*.php', 'tests/*.php', 'tests/**/*.php', 'config/**/*.php'])
    // Validate files using PHP Code Sniffer
        .pipe(phpcs({
            bin: '.\\vendor\\bin\\phpcs.bat',
            standard: '.\\vendor\\cakephp\\cakephp-codesniffer\\CakePHP',
            errorSeverity: 1,
            warningSeverity: 1
        }))
        // Log all problems that was found
        .pipe(phpcs.reporter('log'));
};

gulp.task('default', phpCS);



/**************
 *    PHP     *
 **************/

gulp.task('php_cs', phpCS);

gulp.task('php_unit', function (done) {
    spawn('php', ['vendor/phpunit/phpunit/phpunit'], {stdio: 'inherit'})
        .on('error', done)
        .on('close', function (code) {
            done(code === 0 ? undefined : new Error('PHPUnit exited with code ' + code));
        });
});



/**************
 * Javascript *
 **************/
var srcJsFiles = [
    'webroot/js/script.js'
];

gulp.task('js_lint', function () {
    return gulp.src(srcJsFiles)
        .pipe(jshint())
        .pipe(jshint.reporter(stylish));
});



/**************
 *    LESS    *
 **************/
var srcLessFiles = [
    'webroot/css/style.less'
];

gulp.task('less', function () {
    var cleanCSSPlugin = new LessPluginCleanCSS({advanced: true});
    gulp.src(srcLessFiles)
        .pipe(less({plugins: [cleanCSSPlugin]}))
        .pipe(gulp.dest('webroot/css'));
});


/********************
 * NPM DEPENDENCIES *
 ********************/
gulp.task('copy_npm_dep', function () {
    gulp.src('./node_modules/flatpickr/dist/flatpickr.min.css')
        .pipe(gulp.dest('./webroot/flatpickr/'));

    gulp.src('./node_modules/flatpickr/dist/flatpickr.min.js')
        .pipe(gulp.dest('./webroot/flatpickr/'));
});
