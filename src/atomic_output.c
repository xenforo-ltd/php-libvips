/* glibc defines O_PATH only under _GNU_SOURCE. PHP 8.2+ phpize sets it before this file's
 * system headers; PHP 8.1 sets it only in php_config.h, after them. */
#ifndef _GNU_SOURCE
#define _GNU_SOURCE 1
#endif

#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <errno.h>
#include <fcntl.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <unistd.h>

#include "php.h"
#include "ext/standard/file.h"

#include "compat.h"
#include "file_output.h"

#if PHP_VIPS_ACL_EXTENDED
#include <sys/acl.h>
#elif PHP_VIPS_ACL_XATTR
#include <sys/xattr.h>
#define PHP_VIPS_ACL_ACCESS_XATTR "system.posix_acl_access"
#endif

/* Random bytes in a temporary file name (hex-encoded in the name), and how many names to try. */
#define PHP_VIPS_TEMP_RANDOM_BYTES 12
#define PHP_VIPS_TEMP_ATTEMPTS 16
#define PHP_VIPS_TEMP_NAME_SIZE (sizeof(".vips-.tmp") + 2 * (size_t)PHP_VIPS_TEMP_RANDOM_BYTES)

/* Walk the resolved directory from the root without following a substituted symlink,
 * even in an ancestor. All subsequent filesystem operations use the final descriptor. */
static int php_vips_open_directory(char *directory)
{
	int flags = O_DIRECTORY | O_NOFOLLOW | O_CLOEXEC;
#ifdef O_PATH
	flags |= O_PATH;
#elif defined(O_SEARCH)
	flags |= O_SEARCH;
#else
	flags |= O_RDONLY;
#endif
	int dirfd = open("/", flags);

	if (dirfd < 0 || directory[0] == '\0') {
		return dirfd;
	}
	for (char *part = directory + 1; *part != '\0';) {
		char *slash = strchr(part, '/');
		int next, err;

		if (slash != NULL) {
			*slash = '\0';
		}
		next = openat(dirfd, part, flags);
		err = errno;
		close(dirfd);
		if (slash != NULL) {
			*slash = '/';
		}
		if (next < 0 || slash == NULL) {
			errno = err;
			return next;
		}
		dirfd = next;
		part = slash + 1;
	}
	return dirfd;
}

/* O_EXCL requires a new filename, and both the name and its open stay in dirfd. */
static int php_vips_open_temp(int dirfd, char *name, mode_t mode)
{
	for (int attempt = 0; attempt < PHP_VIPS_TEMP_ATTEMPTS; attempt++) {
		unsigned char bytes[PHP_VIPS_TEMP_RANDOM_BYTES];
		char hex[PHP_VIPS_TEMP_RANDOM_BYTES * 2 + 1];
		int fd;

		if (php_random_bytes(bytes, sizeof(bytes), false) != SUCCESS) {
			errno = EIO;
			return -1;
		}
		for (size_t i = 0; i < sizeof(bytes); i++) {
			hex[i * 2] = "0123456789abcdef"[bytes[i] >> 4];
			hex[i * 2 + 1] = "0123456789abcdef"[bytes[i] & 0x0F];
		}
		hex[sizeof(hex) - 1] = '\0';
		snprintf(name, PHP_VIPS_TEMP_NAME_SIZE, ".vips-%s.tmp", hex);
		fd = openat(dirfd, name, O_WRONLY | O_CREAT | O_EXCL | O_NOFOLLOW | O_CLOEXEC, mode);
		if (fd >= 0 || errno != EEXIST) {
			return fd;
		}
	}
	errno = EEXIST;
	return -1;
}

/*
 * Remove a temporary file after a failure, closing its descriptors (fd, the write descriptor, and hold,
 * the second one macOS keeps; -1 when closed or absent). Through either of them, the file first gets
 * mode 0, so nobody can open it while it goes, and on macOS loses its ACL: an entry that it was given
 * or inherited ("deny delete") would forbid unlinkat(). Linux ACLs cannot forbid deleting a file, and
 * mode 0 also closes their mask. 0, or the errno of a failed unlinkat().
 */
static int php_vips_discard_temp(int dirfd, const char *name, int fd, int hold)
{
	int via = fd >= 0 ? fd : hold;

	if (via >= 0) {
		(void)fchmod(via, 0);
#if PHP_VIPS_ACL_EXTENDED
		acl_t empty = acl_init(0);

		if (empty != NULL) {
			(void)acl_set_fd_np(via, empty, ACL_TYPE_EXTENDED);
			acl_free(empty);
		}
#endif
	}
	if (fd >= 0) {
		close(fd);
	}
	if (hold >= 0) {
		close(hold);
	}
	return unlinkat(dirfd, name, 0) != 0 ? errno : 0;
}

/* Ask the kernel for the creation mode using an empty file, without changing the process umask.
 * Using the same directory also accounts for any default ACL on it. The empty file is named in name
 * (PHP_VIPS_TEMP_NAME_SIZE bytes), which is left holding that name only when the file could not be
 * removed, and is empty otherwise. */
static int php_vips_new_file_mode(int dirfd, mode_t *mode, char *name)
{
	struct stat st;
	int fd = php_vips_open_temp(dirfd, name, 0666);
	int err = 0, unlink_err;

	if (fd < 0) {
		name[0] = '\0';
		return -1;
	}
	if (fstat(fd, &st) != 0) {
		err = errno;
	}
	/* The empty file can inherit a "deny delete" entry from the directory. */
	unlink_err = php_vips_discard_temp(dirfd, name, fd, -1);
	if (unlink_err != 0) {
		err = unlink_err;
	} else {
		name[0] = '\0';
	}
	if (err != 0) {
		errno = err;
		return -1;
	}
	*mode = st.st_mode & 0777;
	return 0;
}

/* write() until done, through EINTR and short writes. -1 with errno set on failure. */
static int php_vips_write_fd(int fd, const char *buf, size_t len)
{
	/* Some systems refuse single writes of 2 GiB or more. */
	const size_t max_chunk = (size_t)1 << 30;

	while (len > 0) {
		ssize_t n = write(fd, buf, len > max_chunk ? max_chunk : len);

		if (n < 0) {
			if (errno == EINTR) {
				continue;
			}
			return -1;
		}
		if (n == 0) {
			errno = EIO;
			return -1;
		}
		buf += n;
		len -= (size_t)n;
	}
	return 0;
}

#if PHP_VIPS_ACL_EXTENDED || PHP_VIPS_ACL_XATTR
/* The filesystem keeps no ACLs. */
static bool php_vips_acl_unsupported(int err)
{
#if defined(EOPNOTSUPP) && EOPNOTSUPP != ENOTSUP
	if (err == EOPNOTSUPP) {
		return true;
	}
#endif
	return err == ENOTSUP;
}

#ifdef PHP_VIPS_TEST_ACL_FAILURE
/* Fault injection, with ENOTSUP as a filesystem that refuses the call would answer.
 * PHP_VIPS_TEST_ACL_SET_FAILURE=1 (test 046f): giving the temporary file an ACL that has entries fails.
 * PHP_VIPS_TEST_ACL_UNSUPPORTED=1 (test 046g): reading the target's ACL and clearing the temporary
 * file's fail, as on a filesystem without ACL support. */
static bool php_vips_acl_test_fault(const char *name)
{
	const char *value = getenv(name);

	if (value != NULL && strcmp(value, "1") == 0) {
		errno = ENOTSUP;
		return true;
	}
	return false;
}
#define php_vips_acl_set_fails() php_vips_acl_test_fault("PHP_VIPS_TEST_ACL_SET_FAILURE")
#define php_vips_acl_unsupported_fault() php_vips_acl_test_fault("PHP_VIPS_TEST_ACL_UNSUPPORTED")
#else
#define php_vips_acl_set_fails() false
#define php_vips_acl_unsupported_fault() false
#endif
#endif

#if PHP_VIPS_ACL_XATTR
/* The target has no access ACL beyond its mode bits. */
static bool php_vips_acl_xattr_absent(int err)
{
#ifdef ENOATTR
	if (err == ENOATTR) {
		return true;
	}
#endif
	return err == ENODATA || php_vips_acl_unsupported(err);
}
#endif

#if PHP_VIPS_ACL_EXTENDED
/*
 * macOS: a second descriptor for the temporary file, so that php_vips_discard_temp() can still reach it
 * after the write descriptor has been closed (a failed renameat()). A separate open with O_EVTONLY
 * (O_NONBLOCK: a FIFO swapped in at the name must not block): a dup() would share the open file, and
 * the checked close() before renameat() would then not flush it (NFS reports deferred write errors
 * there). O_EVTONLY still needs read access, so the caller opens it while the file has mode 0600 and
 * no ACL. Best effort: -1 when it cannot be opened or checked, -2 (errno EEXIST) when the name proves
 * to be another file.
 */
static int php_vips_hold_temp(int dirfd, const char *name, int fd)
{
	struct stat created, held;
	int hold = openat(dirfd, name, O_EVTONLY | O_NONBLOCK | O_NOFOLLOW | O_CLOEXEC);

	if (hold < 0) {
		return -1;
	}
	if (fstat(fd, &created) != 0 || fstat(hold, &held) != 0) {
		close(hold);
		return -1;
	}
	if (created.st_dev != held.st_dev || created.st_ino != held.st_ino) {
		close(hold);
		errno = EEXIST;
		return -2;
	}
	return hold;
}
#endif

/*
 * Give the temporary file tmp_fd its access ACL, before any image data is written to it. target_fd is
 * the descriptor that checked the target (opened relative to the pinned directory, without following
 * a symlink), so the ACL comes from the file whose mode is copied; -1 for a new file, which keeps what
 * the directory gave it, as with file_put_contents(). A target without an ACL leaves the temporary file
 * without one too: entries it inherited from the directory's default ACL would otherwise reach the
 * replacement (and a private file would gain readers). A filesystem without ACL support has none to
 * copy. Any other failure refuses the write, and so does any failure to copy an ACL the target has.
 * On macOS *hold receives the second descriptor (php_vips_hold_temp()), else -1. FAILURE with errno set.
 */
static zend_result php_vips_set_temp_acl(int dirfd, const char *tmp, int target_fd, int tmp_fd, int *hold)
{
	*hold = -1;
#if PHP_VIPS_ACL_EXTENDED
	acl_t inherited = NULL, empty, acl = NULL;
	bool cleared = false, copy;
	int err;

	/* What the directory gave the temporary file: a new file keeps it. */
	if (target_fd < 0) {
		inherited = acl_get_fd_np(tmp_fd, ACL_TYPE_EXTENDED);
		if (inherited == NULL && errno != ENOENT && !php_vips_acl_unsupported(errno)) {
			return FAILURE;
		}
	}
	empty = acl_init(0);
	if (empty == NULL) {
		err = errno;
		goto fail;
	}
	/* With mode 0600 and no ACL (an inherited "deny read" would refuse it), open the second
	 * descriptor. */
	if (!php_vips_acl_unsupported_fault() && fchmod(tmp_fd, 0600) == 0 &&
		acl_set_fd_np(tmp_fd, empty, ACL_TYPE_EXTENDED) == 0) {
		cleared = true;
		*hold = php_vips_hold_temp(dirfd, tmp, tmp_fd);
		if (*hold == -2) {
			*hold = -1;
			err = EEXIST;
			goto fail;
		}
	}
	if (target_fd < 0) {
		/* Give back what the directory gave. */
		if (cleared && inherited != NULL && acl_set_fd_np(tmp_fd, inherited, ACL_TYPE_EXTENDED) != 0) {
			err = errno;
			goto fail;
		}
	} else {
		acl = php_vips_acl_unsupported_fault() ? NULL : acl_get_fd_np(target_fd, ACL_TYPE_EXTENDED);
		copy = acl != NULL;
		if (!copy && errno != ENOENT && !php_vips_acl_unsupported(errno)) {
			err = errno;
			goto fail;
		}
		/* A target without an ACL: an empty one removes the entries the temporary file inherited. */
		if (copy ? php_vips_acl_set_fails() || acl_set_fd_np(tmp_fd, acl, ACL_TYPE_EXTENDED) != 0
				 : !cleared && (php_vips_acl_unsupported_fault() ||
								acl_set_fd_np(tmp_fd, empty, ACL_TYPE_EXTENDED) != 0)) {
			err = errno;
			if (copy || !php_vips_acl_unsupported(err)) {
				goto fail;
			}
		}
	}
	acl_free(empty);
	if (acl != NULL) {
		acl_free(acl);
	}
	if (inherited != NULL) {
		acl_free(inherited);
	}
	return SUCCESS;

fail:
	if (empty != NULL) {
		acl_free(empty);
	}
	if (acl != NULL) {
		acl_free(acl);
	}
	if (inherited != NULL) {
		acl_free(inherited);
	}
	errno = err;
	return FAILURE;
#elif PHP_VIPS_ACL_XATTR
	char *value = NULL;
	ssize_t size = 0, got = -1;
	int err;

	(void)dirfd;
	(void)tmp;
	if (target_fd < 0) {
		return SUCCESS;
	}
	/* The attribute can change size between the two calls. malloc(), not emalloc(): a bailout here
	 * would leave the descriptors open and the temporary file behind. */
	for (int attempt = 0; attempt < 4; attempt++) {
		char *grown;

		size =
			php_vips_acl_unsupported_fault() ? -1 : fgetxattr(target_fd, PHP_VIPS_ACL_ACCESS_XATTR, NULL, 0);
		if (size < 0) {
			break;
		}
		/* An empty attribute is no ACL, and a read of size 0 would only query the size again. */
		if (size == 0) {
			free(value);
			errno = EINVAL;
			return FAILURE;
		}
		grown = realloc(value, (size_t)size);
		if (grown == NULL) {
			free(value);
			errno = ENOMEM;
			return FAILURE;
		}
		value = grown;
		got = fgetxattr(target_fd, PHP_VIPS_ACL_ACCESS_XATTR, value, (size_t)size);
		if (got > size) {
			free(value);
			errno = ERANGE;
			return FAILURE;
		}
		if (got >= 0 || errno != ERANGE) {
			break;
		}
	}
	if (size < 0 || got < 0) {
		err = errno;
		free(value);
		if (size >= 0 || !php_vips_acl_xattr_absent(err)) {
			errno = err;
			return FAILURE;
		}
		/* Only the mode: remove the access ACL the temporary file inherited. */
		if ((php_vips_acl_unsupported_fault() || fremovexattr(tmp_fd, PHP_VIPS_ACL_ACCESS_XATTR) != 0) &&
			!php_vips_acl_xattr_absent(errno)) {
			return FAILURE;
		}
		return SUCCESS;
	}
	if (php_vips_acl_set_fails() ||
		fsetxattr(tmp_fd, PHP_VIPS_ACL_ACCESS_XATTR, value, (size_t)got, 0) != 0) {
		err = errno;
		free(value);
		errno = err;
		return FAILURE;
	}
	free(value);
	return SUCCESS;
#else
	(void)dirfd;
	(void)tmp;
	(void)target_fd;
	(void)tmp_fd;
	return SUCCESS;
#endif
}

/* Encoding can bail out after the directory (and an existing target) has been opened. */
static zend_string *php_vips_encode_pinned(VipsImage *img, php_vips_format f, const php_vips_save_options *o,
										   int dirfd, int target_fd)
{
	zend_string *data;

	zend_try
	{
		data = php_vips_before_libvips_runs() ? php_vips_save_to_string(img, f, o) : NULL;
	}
	zend_catch
	{
		if (target_fd >= 0) {
			close(target_fd);
		}
		close(dirfd);
		zend_bailout();
	}
	zend_end_try();
	return data;
}

/*
 * Plain files: encode into memory, write the bytes to a new temporary file in the target's
 * directory (on the PHP thread, every write checked), then renameat() it over the target. libvips
 * never gets the descriptor: before 8.13 it could not report a failed final flush, so a full disk
 * could have replaced the target with a truncated file. shown/shown_len is the path as given (for
 * messages); fs_path is the path the plain-files wrapper would open (without any "file://").
 */
zend_result php_vips_write_plain(VipsImage *img, const char *shown, size_t shown_len, const char *fs_path,
								 php_vips_format f, const php_vips_save_options *o)
{
	char resolved[MAXPATHLEN];
	char tmp[PHP_VIPS_TEMP_NAME_SIZE];
	char reason_buf[128];
	char message[384];
	const char *reason = NULL;
	char *basename;
	struct stat st;
	bool replace_mode;
	mode_t mode = 0;
	zend_string *data;
	int dirfd, fd, err, unlink_err, target_fd = -1, hold = -1;

	/* Fail before creating anything if the format cannot be written at all. */
	if (php_vips_save_check_format(f) != SUCCESS) {
		return FAILURE;
	}

	/* Absolute, against PHP's working directory (per request in a threaded SAPI), with symlinks
	 * resolved (a dangling one too, to the file it names): the path the plain-files wrapper would
	 * open, so writing to a symlink writes to the file it points to, as file_put_contents() does. */
	if (fs_path[0] == '\0') {
		php_vips_throw_path_error("write", shown, shown_len, strerror(ENOENT));
		return FAILURE;
	}
	errno = 0;
	if (expand_filepath(fs_path, resolved) == NULL) {
		php_vips_throw_path_error("write", shown, shown_len,
								  errno != 0 ? strerror(errno) : "cannot resolve path");
		return FAILURE;
	}
	/* Resolves symlinks in the target's directory and the target itself. */
	if (php_check_open_basedir(resolved) != 0) {
		if (!EG(exception)) {
			php_vips_throw_path_error("write", shown, shown_len, "open_basedir restriction in effect");
		}
		return FAILURE;
	}
	if (EG(exception)) {
		return FAILURE;
	}
	basename = strrchr(resolved, '/');
	if (basename == NULL || basename[1] == '\0') {
		php_vips_throw_path_error("write", shown, shown_len, strerror(EISDIR));
		return FAILURE;
	}
	*basename++ = '\0';
	if (php_check_open_basedir_ex(resolved[0] != '\0' ? resolved : "/", 0) != 0) {
		php_vips_throw_path_error("write", shown, shown_len,
								  "open_basedir does not allow a temporary file in its directory");
		return FAILURE;
	}
	dirfd = php_vips_open_directory(resolved);
	if (dirfd < 0) {
		php_vips_throw_path_error("write", shown, shown_len, strerror(errno));
		return FAILURE;
	}
	replace_mode = fstatat(dirfd, basename, &st, AT_SYMLINK_NOFOLLOW) == 0;
	if (replace_mode) {
		/* renameat() would replace a FIFO, device, socket or substituted symlink. */
		if (!S_ISREG(st.st_mode)) {
			close(dirfd);
			php_vips_throw_path_error("write", shown, shown_len,
									  S_ISDIR(st.st_mode) ? strerror(EISDIR) : "not a regular file");
			return FAILURE;
		}
		/* Check whether the effective IDs can open the file without truncating it. The descriptor
		 * stays open until the replacement has the file's ACL. */
		target_fd = openat(dirfd, basename, O_WRONLY | O_NONBLOCK | O_NOFOLLOW | O_CLOEXEC);
		if (target_fd < 0) {
			err = errno;
			goto write_error;
		}
		if (fstat(target_fd, &st) != 0) {
			err = errno;
			goto write_error;
		}
		if (!S_ISREG(st.st_mode)) {
			close(target_fd);
			close(dirfd);
			php_vips_throw_path_error("write", shown, shown_len, "not a regular file");
			return FAILURE;
		}
		mode = st.st_mode & 0777;
	} else if (errno != ENOENT) {
		err = errno;
		goto write_error;
	}

	/* Path checks may run an error handler. Check again before encoding, with the directory pinned. */
	data = php_vips_encode_pinned(img, f, o, dirfd, target_fd);
	if (data == NULL) {
		if (target_fd >= 0) {
			close(target_fd);
		}
		close(dirfd);
		return FAILURE;
	}

#ifdef PHP_VIPS_TEST_ACL_FAILURE
	/* Fault injection (test 046j): PHP_VIPS_TEST_TARGET_CHMOD=<octal> changes the target's mode while
	 * the image is encoded. */
	if (target_fd >= 0 && getenv("PHP_VIPS_TEST_TARGET_CHMOD") != NULL) {
		(void)fchmod(target_fd, (mode_t)strtol(getenv("PHP_VIPS_TEST_TARGET_CHMOD"), NULL, 8));
	}
#endif
	if (!replace_mode && php_vips_new_file_mode(dirfd, &mode, tmp) != 0) {
		err = errno;
		if (tmp[0] != '\0') {
			snprintf(reason_buf, sizeof(reason_buf), "its temporary file %s could not be removed: %s", tmp,
					 strerror(err));
			reason = reason_buf;
		}
		zend_string_release(data);
		goto write_error;
	}
	fd = php_vips_open_temp(dirfd, tmp, 0600);
	if (fd < 0) {
		err = errno;
		zend_string_release(data);
		goto write_error;
	}
	if (target_fd >= 0) {
		/* The mode as it is now, read beside the ACL and through the same descriptor: an ACL change
		 * (chmod g-rwx) during encoding changes both. */
		if (fstat(target_fd, &st) != 0) {
			err = errno;
			zend_string_release(data);
			goto temp_error;
		}
		mode = st.st_mode & 0777;
	}
	/* Before the mode: on Linux, setting an access ACL sets the mode bits from it. */
	if (php_vips_set_temp_acl(dirfd, tmp, target_fd, fd, &hold) != SUCCESS) {
		err = errno;
		snprintf(reason_buf, sizeof(reason_buf), "cannot copy its ACL to the replacement: %s", strerror(err));
		reason = reason_buf;
		zend_string_release(data);
		goto temp_error;
	}
	if (target_fd >= 0) {
		close(target_fd);
		target_fd = -1;
	}
	if (fchmod(fd, mode) != 0 || php_vips_write_fd(fd, ZSTR_VAL(data), ZSTR_LEN(data)) != 0) {
		err = errno;
		zend_string_release(data);
		goto temp_error;
	}
	zend_string_release(data);

	/* close() reports deferred write errors (NFS, quotas). Atomicity does not require fsync(). */
	err = close(fd) != 0 ? errno : 0;
	fd = -1;
	if (err != 0 || renameat(dirfd, tmp, dirfd, basename) != 0) {
		err = err != 0 ? err : errno;
		goto temp_error;
	}
	if (hold >= 0) {
		close(hold);
	}
	close(dirfd);
	return SUCCESS;

temp_error:
	unlink_err = php_vips_discard_temp(dirfd, tmp, fd, hold);
	if (unlink_err != 0) {
		if (reason == NULL) {
			snprintf(reason_buf, sizeof(reason_buf), "%s", strerror(err));
			reason = reason_buf;
		}
		snprintf(message, sizeof(message), "%s (and its temporary file %s could not be removed: %s)", reason,
				 tmp, strerror(unlink_err));
		reason = message;
	}
write_error:
	if (target_fd >= 0) {
		close(target_fd);
	}
	close(dirfd);
	php_vips_throw_path_error("write", shown, shown_len, reason != NULL ? reason : strerror(err));
	return FAILURE;
}
