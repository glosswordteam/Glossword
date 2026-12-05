<?php

class Glossword_Sniffs_NamingConventions_PrivateMemberUnderscoreSniff implements PHP_CodeSniffer_Sniff
{
    public function register()
    {
        return [T_VARIABLE, T_FUNCTION];
    }

    public function process(PHP_CodeSniffer_File $phpcsFile, $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();

        if ($tokens[$stackPtr]['code'] === T_VARIABLE) {
            $this->_processProperty($phpcsFile, $stackPtr, $tokens);
            return;
        }

        if ($tokens[$stackPtr]['code'] === T_FUNCTION) {
            $this->_processMethod($phpcsFile, $stackPtr, $tokens);
        }
    }

    private function _processProperty(PHP_CodeSniffer_File $phpcsFile, $stackPtr, array $tokens)
    {
        $scopeModifier = $this->_findVisibilityToken($phpcsFile, $stackPtr);
        if ($scopeModifier === false || $tokens[$scopeModifier]['code'] !== T_PRIVATE) {
            return;
        }

        $propertyName = ltrim($tokens[$stackPtr]['content'], '$');
        if (strpos($propertyName, '_') !== 0) {
            $phpcsFile->addError(
                'Private property must start with underscore. Found: %s',
                $stackPtr,
                'PrivatePropertyUnderscoreMissing',
                [$tokens[$stackPtr]['content']]
            );
        }
    }

    private function _processMethod(PHP_CodeSniffer_File $phpcsFile, $stackPtr, array $tokens)
    {
        $scopeModifier = $this->_findVisibilityToken($phpcsFile, $stackPtr);
        if ($scopeModifier === false || $tokens[$scopeModifier]['code'] !== T_PRIVATE) {
            return;
        }

        $namePtr = $phpcsFile->findNext(T_STRING, $stackPtr);
        if ($namePtr === false) {
            return;
        }

        $methodName = $tokens[$namePtr]['content'];
        if (strpos($methodName, '_') !== 0) {
            $phpcsFile->addError(
                'Private method must start with underscore. Found: %s',
                $namePtr,
                'PrivateMethodUnderscoreMissing',
                [$methodName]
            );
        }
    }

    private function _findVisibilityToken(PHP_CodeSniffer_File $phpcsFile, $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();
        $start = max(0, $stackPtr - 10);

        for ($i = $start; $i < $stackPtr; $i++) {
            if (in_array($tokens[$i]['code'], [T_PUBLIC, T_PROTECTED, T_PRIVATE], true)) {
                return $i;
            }
        }

        return false;
    }
}