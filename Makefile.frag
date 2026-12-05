# Developer tooling. Run from the build tree after phpize/configure.
CLANG_BIN := $(wildcard /opt/homebrew/opt/llvm/bin)
CLANG_FORMAT := $(or $(shell command -v clang-format 2>/dev/null),$(CLANG_BIN)/clang-format)
CLANG_TIDY := $(or $(shell command -v clang-tidy 2>/dev/null),$(CLANG_BIN)/clang-tidy)
VIPS_SRC_FILES := $(wildcard $(srcdir)/src/*.c) $(wildcard $(srcdir)/src/*.h) $(srcdir)/php_libvips.h

format:
	$(CLANG_FORMAT) -i $(VIPS_SRC_FILES)

format-check:
	$(CLANG_FORMAT) --dry-run --Werror $(VIPS_SRC_FILES)

compile-db:
	bear -- $(MAKE) -B

lint:
	$(CLANG_TIDY) -p . $(wildcard $(srcdir)/src/*.c)
	cppcheck --enable=warning,style,performance,portability --error-exitcode=1 \
		--suppress=missingIncludeSystem --suppress=unusedFunction --suppress=unknownMacro \
		--include=$(srcdir)/scripts/cppcheck-shims.h -I. src

.PHONY: format format-check compile-db lint
