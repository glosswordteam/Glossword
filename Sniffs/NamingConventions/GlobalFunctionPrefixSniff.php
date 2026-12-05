<?php

class Glossword_Sniffs_NamingConventions_GlobalFunctionPrefixSniff implements PHP_CodeSniffer_Sniff
{
    public function register()
    {
        return [T_FUNCTION];
    }

    public function process(PHP_CodeSniffer_File $phpcsFile, $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();

        $functionNamePtr = $phpcsFile->findNext(T_STRING, $stackPtr);
        if ($functionNamePtr === false) {
            return;
        }

        // Skip methods inside classes/traits/interfaces
        $conditions = isset($tokens[$stackPtr]['conditions']) ? $tokens[$stackPtr]['conditions'] : [];
        if (!empty($conditions)) {
            return;
        }

        $functionName = $tokens[$functionNamePtr]['content'];

        if (!preg_match('/^gw_[a-z0-9]+(?:_[a-z0-9]+)*$/', $functionName)) {
            $phpcsFile->addError(
                'Global function name must use gw_ prefix and snake_case. Found: %s',
                $functionNamePtr,
                'InvalidGlobalFunctionName',
                [$functionName]
            );
        }
    }
}