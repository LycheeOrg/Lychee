<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\BooleanNot\NegatedAndsToPositiveOrsRector;
use Rector\CodeQuality\Rector\BooleanNot\SimplifyDeMorganBinaryRector;
use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Class_\RemoveReadonlyPropertyVisibilityOnReadonlyClassRector;
use Rector\CodeQuality\Rector\ClassMethod\ExplicitReturnNullRector;
use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\FuncCall\SortCallLikeNamedArgsRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\CodeQuality\Rector\Identical\SimplifyBoolIdenticalTrueRector;
use Rector\CodeQuality\Rector\Identical\StrlenZeroToIdenticalEmptyStringRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\CodeQuality\Rector\Include_\AbsolutizeRequireAndIncludePathRector;
use Rector\CodingStyle\Rector\FuncCall\ClosureFromCallableToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\CodingStyle\Rector\String_\SimplifyQuoteEscapeRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveDoubleAssignRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveArgumentFromDefaultParentCallRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveVoidDocblockFromMagicMethodRector;
use Rector\DeadCode\Rector\Concat\RemoveConcatAutocastRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullNamedArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\Node\RemoveNonExistingVarAnnotationRector;
use Rector\DeadCode\Rector\Property\RemoveDefaultValueFromAssignedPropertyRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\DeadCode\Rector\TryCatch\RemoveDeadCatchRector;
use Rector\EarlyReturn\Rector\If_\ChangeIfElseValueAssignToEarlyReturnRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\Switch_\ChangeSwitchToMatchRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\Php83\Rector\ClassConst\AddTypeToConstRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAllRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAnyRector;
use Rector\Php84\Rector\MethodCall\NewMethodCallWithoutParenthesesRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassLike\AddVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanConstReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanStrictReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\NarrowObjectReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\PrivateMethodReturnTypeFromStrictNewArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNeverTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNullableTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromReturnDirectArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromReturnNewRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictFluentReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNewArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StringReturnTypeFromStrictStringReturnsRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector;
use Rector\TypeDeclaration\Rector\Function_\AddFunctionVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use Rector\TypeDeclarationDocblocks\Rector\ClassMethod\AddReturnDocblockForCommonObjectDenominatorRector;
use Rector\TypeDeclarationDocblocks\Rector\Property\MergePhpstanDocTagIntoNativeRector;
use Scripts\Rector\VariableCasingRector;

$rectorConfig = RectorConfig::configure()
	->withPaths([
		__DIR__ . '/app',
		__DIR__ . '/bootstrap',
		__DIR__ . '/config',
		__DIR__ . '/database',
		__DIR__ . '/lang',
		__DIR__ . '/public',
		__DIR__ . '/resources',
		__DIR__ . '/routes',
		__DIR__ . '/scripts',
		__DIR__ . '/tests',
	])
	->withPhpSets()
	// match .php-cs-fixer.php, so reprinted docblocks keep their tabs
	->withIndent("\t", 1)
	->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true, typeDeclarationDocblocks: true);

$rectorConfig->withImportNames(importShortClasses: false, removeUnusedImports: false);

$rectorConfig->withRules([
	VariableCasingRector::class,
	AddTypeToConstRector::class,
	AbsolutizeRequireAndIncludePathRector::class,
	SafeDeclareStrictTypesRector::class,
	RemoveUselessParamTagRector::class,
	RemoveUselessReturnTagRector::class,
	RemoveUselessVarTagRector::class,
	RemoveVoidDocblockFromMagicMethodRector::class,
	ReadOnlyClassRector::class,
	AddArrowFunctionReturnTypeRector::class,
	AddVoidReturnTypeWhereNoReturnRector::class,
	BoolReturnTypeFromBooleanConstReturnsRector::class,
	RemoveArgumentFromDefaultParentCallRector::class,
	SimplifyUselessVariableRector::class,
	RemoveConcatAutocastRector::class,
	SimplifyQuoteEscapeRector::class,
	SimplifyBoolIdenticalTrueRector::class,
	RemoveDoubleAssignRector::class,
	RemoveDeadCatchRector::class,
	RemoveDefaultValueFromAssignedPropertyRector::class,
	RemoveNullArgOnNullDefaultParamRector::class,
	RemoveNullNamedArgOnNullDefaultParamRector::class,
	BoolReturnTypeFromBooleanStrictReturnsRector::class,
	PrivateMethodReturnTypeFromStrictNewArrayRector::class,
	ReturnNeverTypeRector::class,
	FunctionFirstClassCallableRector::class,
	PrivatizeFinalClassPropertyRector::class,
	ClosureFromCallableToFirstClassCallableRector::class,
	NewMethodCallWithoutParenthesesRector::class,
	ForeachToArrayAnyRector::class,
	ReturnTypeFromReturnDirectArrayRector::class,
	ReturnTypeFromReturnNewRector::class,
	ReturnTypeFromStrictFluentReturnRector::class,
	NegatedAndsToPositiveOrsRector::class,
	ReturnTypeFromStrictNewArrayRector::class,
	ClosureReturnTypeRector::class,
	AddFunctionVoidReturnTypeWhereNoReturnRector::class,
	StringReturnTypeFromStrictStringReturnsRector::class,
	TypedPropertyFromAssignsRector::class,
	ReadOnlyPropertyRector::class,
	RemoveAlwaysElseRector::class,
	AddArrowFunctionParamArrayWhereDimFetchRector::class,
	SimplifyIfReturnBoolRector::class,
	ExplicitReturnNullRector::class,
	MergePhpstanDocTagIntoNativeRector::class,
	RemoveReadonlyPropertyVisibilityOnReadonlyClassRector::class,
	RepeatedOrEqualToInArrayRector::class,
	RestoreDefaultNullToNullableTypePropertyRector::class,
	ReturnNullableTypeRector::class,
	ChangeIfElseValueAssignToEarlyReturnRector::class,
	StringClassNameToClassConstantRector::class,
	InlineArrayReturnAssignRector::class,
	NarrowObjectReturnTypeRector::class,
	SimplifyDeMorganBinaryRector::class,
	StrlenZeroToIdenticalEmptyStringRector::class,
	SortCallLikeNamedArgsRector::class,
])->withSkip([
	VariableCasingRector::class => [
		__DIR__ . '/app/Assets/ArrayToTextTable.php',
	],
	// dns_get_record() returns false on failure, Safe would make it throw
	ClosureFromCallableToFirstClassCallableRector::class => [
		__DIR__ . '/app/Services/UrlValidation.php',
	],
	// loaded before the PHP version is known, keep the syntax of older versions
	ForeachToArrayAllRector::class => [
		__DIR__ . '/bootstrap/PanicAttack.php',
	],
	FunctionFirstClassCallableRector::class => [
		__DIR__ . '/bootstrap/initialize.php',
	],
	__DIR__ . '/app/Metadata/Laminas/Unicode.php',
	// may be done in another PR
	ClassPropertyAssignToConstructorPromotionRector::class,
	ChangeSwitchToMatchRector::class,

	// Ignore all the test directory for now...
	__DIR__ . '/tests/*',
	// Ignore all hprof related files
	__DIR__ . '/public/vendor/xhprof/*',
	// keep fully qualified names in routes, imports would double the code there
	__DIR__ . '/routes',

	SafeDeclareStrictTypesRector::class,
	ExplicitNullableObjectInstanceRector::class,
	// drops a @var the return type needs
	RemoveNonExistingVarAnnotationRector::class => [
		__DIR__ . '/app/Factories/AlbumFactory.php',
	],
	// conflicts with the parent array<string, mixed> return type
	AddReturnDocblockForCommonObjectDenominatorRector::class => [
		__DIR__ . '/app/Mcp/Tools/GetPhotoTool.php',
		__DIR__ . '/app/Mcp/Tools/ListAlbumsTool.php',
	],
	SimplifyQuoteEscapeRector::class => [
		__DIR__ . '/lang',
	],
]);

return $rectorConfig;